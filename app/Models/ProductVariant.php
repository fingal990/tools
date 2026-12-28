<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use App\Support\Money;
use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'name', 'name_zh', 'sku', 'options', 'price', 'quantity', 'sort_order'])]
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory, HasLocalizedFields;

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The variant price (or the product price), with any running sale applied.
     */
    public function effectivePrice(): int
    {
        return $this->product->applySale($this->price ?? $this->product->price);
    }

    public function formattedPrice(): string
    {
        return Money::format($this->effectivePrice());
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'price' => 'integer',
            'quantity' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
