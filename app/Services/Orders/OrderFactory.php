<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Models\Admin;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Quote;
use App\Models\User;
use App\Services\Checkout\CheckoutService;
use App\Services\Sales\FollowUp;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Orders created by staff (后台开单): from a quotation or from scratch, at the negotiated prices.
 * Filled in like a checkout order (token, number, currency, item snapshots, first history row), but
 * source = admin, paid by bank transfer only (payment_method bank_transfer) and without a payment deadline.
 * Stock-tracked products are checked and reserved under a row lock; made-to-order products and free-text
 * lines take no stock. The customer is the account with the order's e-mail, or a new account.
 */
class OrderFactory
{
    public function __construct(private readonly FollowUp $followUp) {}

    /**
     * Made from a quotation: the quotation becomes 已成交 with a follow-up note naming the order.
     *
     * @throws ValidationException when a line is out of stock or the quotation already has an order.
     */
    public function createFromAdmin(AdminOrderData $data, Admin $by): Order
    {
        return DB::transaction(function () use ($data, $by): Order {
            $quote = $data->quoteId !== null ? Quote::query()->lockForUpdate()->findOrFail($data->quoteId) : null;

            if ($quote !== null && ($existing = $quote->activeOrder()) !== null) {
                throw ValidationException::withMessages(['quote_id' => "报价单 {$quote->number} 已经生成了订单 #{$existing->number}，不能再生成一张。"]);
            }

            [$products, $variants] = $this->lockStock($data->lines);
            $customer = $this->customer($data);

            $order = Order::query()->create([
                ...$this->attributes($data, $customer),
                'token' => Str::random(40),
                'status' => OrderStatus::Pending,
                'currency' => config('shop.currency'),
                'payment_method' => 'bank_transfer',
                'expires_at' => null,
                'source' => Order::SOURCE_ADMIN,
                'quote_id' => $quote?->id,
                'created_by_admin_id' => $by->id,
            ]);
            $order->update(['number' => (string) (Order::NUMBER_OFFSET + $order->id)]);

            $this->addLines($order, $data->lines, $products, $variants);

            $order->history()->create([
                'to_status' => OrderStatus::Pending,
                'note' => $quote !== null ? "Order created by staff from quotation {$quote->number}." : 'Order created by staff.',
                'admin_id' => $by->id,
            ]);

            if ($quote !== null) {
                $this->followUp->apply($quote, $by, QuoteStatus::Won, false, "已生成订单 #{$order->number}");
            }

            return $order->setRelation('user', $customer);
        });
    }

    /**
     * Replaces the lines, prices and customer of an order nobody has paid for yet: the old lines' stock goes
     * back first, then the new lines are checked and reserved. Nothing changes when a line is out of stock.
     *
     * @throws InvalidArgumentException when the order can no longer be edited (money arrived, canceled…).
     * @throws ValidationException when a line is out of stock.
     */
    public function updateFromAdmin(Order $order, AdminOrderData $data, Admin $by): Order
    {
        return DB::transaction(function () use ($order, $data, $by): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! $locked->isEditableByStaff()) {
                throw new InvalidArgumentException("Order {$locked->number} can no longer be edited.");
            }

            $old = $locked->items()->get();
            [$products, $variants] = $this->lockStock($data->lines, $old);

            foreach ($old as $item) {
                // Made-to-order and free-text lines took no stock.
                if ($item->stock_reserved === false) {
                    continue;
                }

                $item->product_variant_id !== null
                    ? $variants->get($item->product_variant_id)?->increment('quantity', $item->quantity)
                    : $products->get($item->product_id)?->increment('quantity', $item->quantity);
            }

            $locked->items()->delete();
            $customer = $this->customer($data);
            $locked->update($this->attributes($data, $customer));
            $this->addLines($locked, $data->lines, $products, $variants);

            $locked->history()->create([
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'note' => 'Order updated by staff.',
                'admin_id' => $by->id,
            ]);

            $order->setRawAttributes($locked->getAttributes(), true);

            return $order->setRelation('user', $customer);
        });
    }

    /**
     * Columns both creating and editing write.
     *
     * @return array<string, mixed>
     */
    private function attributes(AdminOrderData $data, User $customer): array
    {
        return [
            'user_id' => $customer->id,
            'email' => $customer->email,
            'subtotal' => $data->subtotal(),
            'discount_total' => $data->discount,
            'shipping_total' => $data->shipping,
            'tax_total' => $data->tax,
            'total' => $data->total(),
            'shipping_address' => array_intersect_key($data->address, array_flip(CheckoutService::ADDRESS_FIELDS)),
            'shipping_method_id' => null,
            'shipping_method_name' => $data->shippingMethodName,
            'deposit_amount' => $data->depositAmount(),
            'payment_terms' => $data->paymentTerms,
        ];
    }

    /**
     * The customer account with this e-mail (any letter case); without one a new account is created from the
     * contact details, with a random password and no e-mail (the customer sets a password with "Forgot password",
     * or staff send a reset link from the customer page). Existing accounts are not changed.
     */
    private function customer(AdminOrderData $data): User
    {
        $existing = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($data->email)])->first();

        if ($existing !== null) {
            return $existing;
        }

        $customer = new User([
            'name' => $data->customerName,
            'email' => $data->email,
            'company' => $data->company,
            'phone' => $data->phone,
            'country_code' => $data->address['country_code'] ?? null,
        ]);
        $customer->forceFill(['password' => Str::password(40), 'is_active' => true])->save();

        return $customer;
    }

    /**
     * Locks the products and variants of the new lines (and of the old lines being replaced) in ID order,
     * like the checkout, so two orders cannot take the last unit at the same time.
     *
     * @param  list<AdminOrderLine>  $lines
     * @param  Collection<int, OrderItem>|null  $old
     * @return array{0: Collection<int, Product>, 1: Collection<int, ProductVariant>}
     */
    private function lockStock(array $lines, ?Collection $old = null): array
    {
        $old ??= collect();
        $productIds = collect($lines)->pluck('productId')->merge($old->pluck('product_id'))->filter()->unique();
        $variantIds = collect($lines)->pluck('variantId')->merge($old->pluck('product_variant_id'))->filter()->unique();

        $products = Product::query()->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->withCount('variants')->get()->keyBy('id');
        $variants = ProductVariant::query()->whereIn('id', $variantIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        return [$products, $variants];
    }

    /**
     * Writes the item snapshots and takes the stock of stock-tracked products.
     *
     * @param  list<AdminOrderLine>  $lines
     * @param  Collection<int, Product>  $products
     * @param  Collection<int, ProductVariant>  $variants
     *
     * @throws ValidationException naming the line (items.N.…) that cannot be ordered.
     */
    private function addLines(Order $order, array $lines, Collection $products, Collection $variants): void
    {
        foreach (array_values($lines) as $i => $line) {
            $product = $line->productId !== null ? $products->get($line->productId) : null;
            $variant = $line->variantId !== null ? $variants->get($line->variantId) : null;

            if ($line->productId !== null && $product === null) {
                throw ValidationException::withMessages(["items.{$i}.name" => "{$line->name}：这个商品已经被删除，请删掉这一行后重新添加。"]);
            }

            if ($variant !== null && $variant->product_id !== $product?->id) {
                throw ValidationException::withMessages(["items.{$i}.product_variant_id" => "{$line->name}：规格和商品对不上，请删掉这一行后重新搜索。"]);
            }

            if ($product !== null && $variant === null && $product->variants_count > 0) {
                throw ValidationException::withMessages(["items.{$i}.product_variant_id" => '这个商品有规格，请重新搜索并选择具体规格。']);
            }

            // Made-to-order products and free-text lines have no stock to reserve.
            $reserve = $product !== null && $product->tracksStock();

            if ($reserve) {
                $stock = ($variant ?? $product)->quantity;
                $name = $product->name.($variant ? " ({$variant->name})" : '');

                if ($line->quantity > $stock) {
                    throw ValidationException::withMessages(["items.{$i}.quantity" => $stock > 0 ? "{$name} 库存不足：只剩 {$stock} 件。" : "{$name} 已经没有库存。"]);
                }

                // decrement() also lowers the loaded quantity, so a second line of the same product sees what is left.
                ($variant ?? $product)->decrement('quantity', $line->quantity);
            }

            $order->items()->create([
                'product_id' => $product?->id,
                'product_variant_id' => $variant?->id,
                'name' => $line->name,
                'variant_name' => $variant?->name,
                'sku' => $line->sku ?? $variant?->sku ?? $product?->sku,
                'note' => $line->note,
                'unit_price' => $line->unitPrice,
                'quantity' => $line->quantity,
                'line_total' => $line->lineTotal(),
                'stock_reserved' => $reserve,
            ]);
        }
    }
}
