<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Unit price (cents, before any sale) from min_quantity units upwards.
 */
#[Fillable(['product_id', 'min_quantity', 'price', 'sort_order'])]
class ProductPriceTier extends Model
{
    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_quantity' => 'integer',
            'price' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
