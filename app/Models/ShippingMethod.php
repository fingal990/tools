<?php

namespace App\Models;

use Database\Factories\ShippingMethodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['shipping_zone_id', 'name', 'description', 'base_price', 'price_per_kg', 'free_over', 'is_active', 'sort_order'])]
class ShippingMethod extends Model
{
    /** @use HasFactory<ShippingMethodFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<ShippingZone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }

    /**
     * Shipping cost in cents for a cart with this weight (grams) and subtotal (cents).
     */
    public function priceFor(int $weightGrams, int $subtotal): int
    {
        if ($this->free_over !== null && $subtotal >= $this->free_over) {
            return 0;
        }

        $startedKilograms = (int) ceil(max(0, $weightGrams) / 1000);

        return $this->base_price + $this->price_per_kg * $startedKilograms;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_price' => 'integer',
            'price_per_kg' => 'integer',
            'free_over' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
