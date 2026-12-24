<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use App\Support\Money;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'brand_id', 'name', 'slug', 'sku', 'short_description', 'description',
    'price', 'compare_at_price', 'quantity', 'weight', 'images',
    'is_active', 'is_featured', 'meta_title', 'meta_description',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasSlug;

    /**
     * Search terms shorter than InnoDB's default minimum token size are
     * matched with LIKE instead of the FULLTEXT index.
     */
    private const FULLTEXT_MIN_LENGTH = 3;

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order');
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $words = preg_split('/[^\pL\pN]+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $useFullText = in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'])
            && min(array_map('mb_strlen', $words)) >= self::FULLTEXT_MIN_LENGTH;

        if ($useFullText) {
            // Boolean mode: every word required, prefix match ("shir" finds "shirt").
            $booleanTerm = implode(' ', array_map(fn (string $word) => "+{$word}*", $words));

            $query->whereFullText(['name', 'short_description', 'description'], $booleanTerm, ['mode' => 'boolean']);

            return;
        }

        foreach ($words as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';

            $query->where(fn (Builder $q) => $q
                ->where('name', 'like', $like)
                ->orWhere('sku', 'like', $like)
                ->orWhere('short_description', 'like', $like));
        }
    }

    public function imageUrl(): ?string
    {
        $path = $this->images[0] ?? null;

        return $path ? Storage::disk('public')->url($path) : null;
    }

    /**
     * @return list<string>
     */
    public function imageUrls(): array
    {
        return array_map(
            fn (string $path) => Storage::disk('public')->url($path),
            array_values($this->images ?? []),
        );
    }

    public function formattedPrice(): string
    {
        return Money::format($this->price);
    }

    public function isOnSale(): bool
    {
        return $this->compare_at_price !== null && $this->compare_at_price > $this->price;
    }

    public function hasVariants(): bool
    {
        return $this->variants->isNotEmpty();
    }

    public function stock(): int
    {
        return $this->hasVariants()
            ? (int) $this->variants->sum('quantity')
            : $this->quantity;
    }

    public function inStock(): bool
    {
        return $this->stock() > 0;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'images' => 'array',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'price' => 'integer',
            'compare_at_price' => 'integer',
            'quantity' => 'integer',
            'weight' => 'integer',
        ];
    }
}
