<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id'])]
class Cart extends Model
{
    use Prunable;

    /**
     * Guest carts untouched for this many days are deleted by `model:prune`.
     */
    public const GUEST_CART_LIFETIME_DAYS = 30;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class)->oldest('id');
    }

    /**
     * Total quantity of all lines, shown in the header.
     */
    public function itemCount(): int
    {
        return (int) $this->items->sum('quantity');
    }

    /**
     * Sum of line totals in cents, before shipping and tax.
     */
    public function subtotal(): int
    {
        return $this->items->sum(fn (CartItem $item) => $item->lineTotal());
    }

    /**
     * @return Builder<Cart>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->whereNull('user_id')
            ->where('updated_at', '<', now()->subDays(self::GUEST_CART_LIFETIME_DAYS));
    }
}
