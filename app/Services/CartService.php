<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Finds the shopper's cart and changes its contents.
 *
 * Signed-in customers have one cart linked to their account. Guests get a
 * cart whose ID is kept in an encrypted cookie for 30 days; it is merged
 * into the account cart when they sign in.
 */
class CartService
{
    public const COOKIE = 'cart';

    private ?Cart $cart = null;

    /**
     * Most units of one product (or variant) in a cart line: config('shop.max_line_quantity').
     */
    public static function maxLineQuantity(): int
    {
        return max(1, (int) config('shop.max_line_quantity', 9999));
    }

    /**
     * The current cart, or null when the shopper has not added anything yet.
     */
    public function current(): ?Cart
    {
        if ($this->cart) {
            return $this->cart;
        }

        $user = $this->user();

        // Query instead of using $user->cart: Eloquent caches a loaded relation,
        // so a "no cart yet" result would hide a cart created later on.
        $cart = $user
            ? Cart::query()->where('user_id', $user->id)->first()
            : $this->guestCart();

        return $this->cart = $cart?->load(['items.product.priceTiers', 'items.variant.product']);
    }

    public function currentOrCreate(): Cart
    {
        if ($cart = $this->current()) {
            return $cart;
        }

        $user = $this->user();
        $cart = Cart::query()->create(['user_id' => $user?->id]);

        if (! $user) {
            $this->rememberGuestCart($cart);
        }

        return $this->cart = $cart->setRelation('items', collect());
    }

    public function count(): int
    {
        return $this->current()?->itemCount() ?? 0;
    }

    /**
     * @throws ValidationException when the product cannot be added.
     */
    public function add(Product $product, ?ProductVariant $variant, int $quantity): CartItem
    {
        $this->assertPurchasable($product, $variant);

        $cart = $this->currentOrCreate();

        $item = $cart->items()->firstOrNew([
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
        ]);

        $newQuantity = ($item->exists ? $item->quantity : 0) + $quantity;
        $this->assertQuantityAvailable($newQuantity, $product->tracksStock() ? ($variant ? $variant->quantity : $product->quantity) : null);

        $item->quantity = $newQuantity;
        $item->save();

        $this->forgetLoadedCart();

        return $item;
    }

    /**
     * @throws ValidationException when the quantity exceeds the stock.
     */
    public function update(CartItem $item, int $quantity): void
    {
        $this->assertOwned($item);
        $this->assertQuantityAvailable($quantity, $item->product->tracksStock() ? $item->availableStock() : null);

        $item->update(['quantity' => $quantity]);
        $this->forgetLoadedCart();
    }

    public function remove(CartItem $item): void
    {
        $this->assertOwned($item);

        $item->delete();
        $item->cart->touch();
        $this->forgetLoadedCart();
    }

    /**
     * Move the guest cart from the cookie into the customer's cart after sign-in.
     * Quantities of matching lines are added together, capped at the stock.
     */
    public function mergeGuestCartInto(User $user): void
    {
        $guestCart = $this->guestCart();

        if (! $guestCart) {
            return;
        }

        DB::transaction(function () use ($guestCart, $user): void {
            $userCart = $user->cart()->first();

            if (! $userCart) {
                $guestCart->update(['user_id' => $user->id]);

                return;
            }

            foreach ($guestCart->items()->with(['product', 'variant'])->get() as $guestItem) {
                $existing = $userCart->items()
                    ->where('product_id', $guestItem->product_id)
                    ->where('product_variant_id', $guestItem->product_variant_id)
                    ->first();

                if ($existing) {
                    $existing->update([
                        'quantity' => max(1, min(
                            $existing->quantity + $guestItem->quantity,
                            $guestItem->product->tracksStock() ? $guestItem->availableStock() : PHP_INT_MAX,
                            self::maxLineQuantity(),
                        )),
                    ]);
                } else {
                    $guestItem->update(['cart_id' => $userCart->id]);
                }
            }

            $guestCart->delete();
        });

        Cookie::queue(Cookie::forget(self::COOKIE));
        $this->forgetLoadedCart();
    }

    private function assertPurchasable(Product $product, ?ProductVariant $variant): void
    {
        if (! $product->is_active) {
            throw ValidationException::withMessages(['product_id' => 'This product is no longer available.']);
        }

        if ($product->variants()->exists()) {
            if (! $variant || $variant->product_id !== $product->id) {
                throw ValidationException::withMessages(['variant_id' => 'Please choose an option.']);
            }
        } elseif ($variant) {
            throw ValidationException::withMessages(['variant_id' => 'This product has no options.']);
        }
    }

    /**
     * @param  int|null  $stock  units left, or null for made-to-order products
     */
    private function assertQuantityAvailable(int $quantity, ?int $stock): void
    {
        if ($stock !== null && $stock <= 0) {
            throw ValidationException::withMessages(['quantity' => 'This item is out of stock.']);
        }

        if ($stock !== null && $quantity > $stock) {
            throw ValidationException::withMessages(['quantity' => "Only {$stock} left in stock."]);
        }

        if ($quantity > self::maxLineQuantity()) {
            throw ValidationException::withMessages(['quantity' => 'You can buy up to '.number_format(self::maxLineQuantity()).' of an item.']);
        }
    }

    /**
     * Cart item IDs come from the request, so make sure they belong to this shopper.
     */
    private function assertOwned(CartItem $item): void
    {
        abort_unless($this->current() && $item->cart_id === $this->current()->id, 404);
    }

    private function guestCart(): ?Cart
    {
        $id = request()->cookie(self::COOKIE);

        if (! is_numeric($id)) {
            return null;
        }

        return Cart::query()->whereKey((int) $id)->whereNull('user_id')->first();
    }

    private function rememberGuestCart(Cart $cart): void
    {
        Cookie::queue(self::COOKIE, (string) $cart->id, Cart::GUEST_CART_LIFETIME_DAYS * 24 * 60);
    }

    private function user(): ?User
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User ? $user : null;
    }

    private function forgetLoadedCart(): void
    {
        $this->cart = null;
    }
}
