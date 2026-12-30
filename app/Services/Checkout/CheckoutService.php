<?php

namespace App\Services\Checkout;

use App\Enums\OrderStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    /**
     * Address fields copied onto the order.
     */
    public const ADDRESS_FIELDS = [
        'first_name', 'last_name', 'company', 'line1', 'line2',
        'city', 'state', 'postal_code', 'country_code', 'phone',
    ];

    public function __construct(
        private readonly ShippingCalculator $shipping,
        private readonly TaxCalculator $taxes,
    ) {}

    /**
     * @param  Collection<int, CartItem>  $items
     * @param  array<string, mixed>  $address
     * @param  string|null  $couponCode  code typed by the customer; without one the best automatic promotion applies
     */
    public function quote(Collection $items, array $address, ?int $shippingMethodId, ?string $couponCode = null, ?string $email = null): Quote
    {
        $subtotal = $items->sum(fn (CartItem $item) => $item->lineTotal());
        $weight = $items->sum(fn (CartItem $item) => ($item->product->weight ?? 0) * $item->quantity);

        $options = $this->shipping->optionsFor($address['country_code'], $weight, $subtotal);
        $chosen = $options->first(fn (ShippingOption $option) => $option->method->id === $shippingMethodId)
            ?? $options->first();
        $shippingPrice = $chosen?->price ?? 0;

        [$coupon, $couponError] = $this->findCoupon($couponCode, $subtotal, $email, $shippingPrice);
        [$itemDiscount, $shippingDiscount] = $coupon?->discountFor($subtotal, $shippingPrice) ?? [0, 0];

        // Tax is charged on what the customer actually pays.
        $taxRate = $this->taxes->rateFor($address['country_code'], $address['state'] ?? null);
        $tax = $taxRate?->taxOn($subtotal - $itemDiscount, $shippingPrice - $shippingDiscount) ?? 0;

        return new Quote($subtotal, $weight, $options, $chosen, $taxRate, $tax, $coupon, $itemDiscount, $shippingDiscount, $couponError);
    }

    /**
     * The coupon for this code, or the automatic promotion that saves the most.
     *
     * @return array{0: ?Coupon, 1: ?string} coupon and, for a rejected code, the reason
     */
    private function findCoupon(?string $code, int $subtotal, ?string $email, int $shipping): array
    {
        if (filled($code)) {
            $coupon = Coupon::query()->where('code', Str::upper(trim($code)))->first();
            $reason = $coupon ? $coupon->rejectionReason($subtotal, $email) : 'This code is not valid.';

            return $reason === null ? [$coupon, null] : [null, $reason];
        }

        $best = Coupon::query()
            ->where('is_automatic', true)
            ->where('is_active', true)
            ->get()
            ->filter(fn (Coupon $coupon) => $coupon->rejectionReason($subtotal, $email) === null)
            ->sortByDesc(fn (Coupon $coupon) => array_sum($coupon->discountFor($subtotal, $shipping)))
            ->first();

        return [$best && array_sum($best->discountFor($subtotal, $shipping)) > 0 ? $best : null, null];
    }

    /**
     * Turns the cart into a pending order and reserves its stock.
     *
     * Product and variant rows are locked for the whole transaction, so two
     * shoppers cannot buy the last unit at the same time.
     *
     * @param  array<string, mixed>  $address
     *
     * @throws ValidationException when the cart, shipping or total changed.
     */
    public function placeOrder(
        Cart $cart,
        string $email,
        array $address,
        int $shippingMethodId,
        string $paymentMethod,
        int $expectedTotal,
        ?User $user = null,
        ?string $note = null,
        ?string $couponCode = null,
    ): Order {
        return DB::transaction(function () use ($cart, $email, $address, $shippingMethodId, $paymentMethod, $expectedTotal, $user, $note, $couponCode): Order {
            $items = $this->lockedItems($cart);

            $quote = $this->quote($items, $address, $shippingMethodId, $couponCode, $email);

            if ($quote->couponError !== null) {
                throw ValidationException::withMessages(['coupon' => $quote->couponError]);
            }

            if ($quote->coupon) {
                $this->claimCoupon($quote->coupon, $quote->subtotal, $email);
            }

            if (! $quote->canShip() || $quote->shipping->method->id !== $shippingMethodId) {
                throw ValidationException::withMessages(['shipping_method_id' => 'Please choose a shipping method.']);
            }

            if ($quote->total() !== $expectedTotal) {
                throw ValidationException::withMessages(['total' => 'Prices or shipping costs have changed. Please check your order and try again.']);
            }

            $order = Order::query()->create([
                'token' => Str::random(40),
                'user_id' => $user?->id,
                'email' => $email,
                'status' => OrderStatus::Pending,
                'currency' => config('shop.currency'),
                'subtotal' => $quote->subtotal,
                'discount_total' => $quote->discount(),
                'coupon_id' => $quote->coupon?->id,
                'coupon_code' => $quote->coupon ? ($quote->coupon->code ?? $quote->coupon->name) : null,
                'shipping_total' => $quote->shippingTotal(),
                'tax_total' => $quote->tax,
                'total' => $quote->total(),
                'shipping_address' => array_intersect_key($address, array_flip(self::ADDRESS_FIELDS)),
                'shipping_method_id' => $quote->shipping->method->id,
                'shipping_method_name' => $quote->shipping->method->name,
                'tax_name' => $quote->taxRate?->name,
                'tax_rate' => $quote->taxRate?->rate,
                'payment_method' => $paymentMethod,
                'customer_note' => $note,
                'expires_at' => now()->addMinutes(config('payments.pending_order_minutes')),
            ]);

            $order->update(['number' => (string) (Order::NUMBER_OFFSET + $order->id)]);

            foreach ($items as $item) {
                // Made-to-order products have no stock to reserve.
                $reserve = $item->product->tracksStock();

                $order->items()->create([
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'name' => $item->product->name,
                    'variant_name' => $item->variant?->name,
                    'sku' => $item->variant?->sku ?? $item->product->sku,
                    'unit_price' => $item->unitPrice(),
                    'quantity' => $item->quantity,
                    'line_total' => $item->lineTotal(),
                    'stock_reserved' => $reserve,
                ]);

                if ($reserve) {
                    ($item->variant ?? $item->product)->decrement('quantity', $item->quantity);
                }
            }

            $order->history()->create(['to_status' => OrderStatus::Pending, 'note' => 'Order placed.']);

            $cart->delete();

            return $order;
        });
    }

    /**
     * Counts one use of the coupon. The row is locked so a code with one use
     * left cannot be spent by two orders at once.
     *
     * @throws ValidationException when the coupon ran out in the meantime.
     */
    private function claimCoupon(Coupon $coupon, int $subtotal, string $email): void
    {
        $locked = Coupon::query()->lockForUpdate()->findOrFail($coupon->id);

        if ($reason = $locked->rejectionReason($subtotal, $email)) {
            throw ValidationException::withMessages(['coupon' => $reason]);
        }

        $locked->increment('times_used');
    }

    /**
     * Cart items with their product and variant rows locked FOR UPDATE.
     *
     * @return Collection<int, CartItem>
     *
     * @throws ValidationException when an item cannot be bought.
     */
    private function lockedItems(Cart $cart): Collection
    {
        $items = $cart->items()->get();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
        }

        // Lock in ID order so concurrent checkouts cannot deadlock.
        $products = Product::query()
            ->whereIn('id', $items->pluck('product_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->with('priceTiers')
            ->get()
            ->keyBy('id');

        $variants = ProductVariant::query()
            ->whereIn('id', $items->pluck('product_variant_id')->filter())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($items as $item) {
            $product = $products->get($item->product_id);
            $variant = $item->product_variant_id ? $variants->get($item->product_variant_id) : null;

            $item->setRelation('product', $product);
            $item->setRelation('variant', $variant?->setRelation('product', $product));

            if ($problem = $item->problem()) {
                throw ValidationException::withMessages(['cart' => "{$product->name}: {$problem}"]);
            }
        }

        return $items;
    }
}
