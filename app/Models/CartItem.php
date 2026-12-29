<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['cart_id', 'product_id', 'product_variant_id', 'quantity'])]
class CartItem extends Model
{
    /**
     * Keep the cart's updated_at fresh so active guest carts are not pruned.
     *
     * @var list<string>
     */
    protected $touches = ['cart'];

    /**
     * @return BelongsTo<Cart, $this>
     */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * Current unit price in cents. Prices are read live, not stored in the cart.
     */
    public function unitPrice(): int
    {
        // Volume prices depend on the line quantity.
        return $this->product->unitPriceFor($this->quantity, $this->variant);
    }

    public function lineTotal(): int
    {
        return $this->unitPrice() * $this->quantity;
    }

    public function availableStock(): int
    {
        return $this->variant ? $this->variant->quantity : $this->product->quantity;
    }

    /**
     * Why this line cannot be bought as-is, or null when it can.
     */
    public function problem(): ?string
    {
        if (! $this->product->is_active) {
            return 'This product is no longer available.';
        }

        if ($this->product_variant_id === null && $this->product->variants()->exists()) {
            return 'Options have changed. Please remove this item and add it again.';
        }

        if (! $this->product->tracksStock()) {
            return null;
        }

        $stock = $this->availableStock();

        if ($stock <= 0) {
            return 'Out of stock.';
        }

        if ($this->quantity > $stock) {
            return "Only {$stock} left in stock.";
        }

        return null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }
}
