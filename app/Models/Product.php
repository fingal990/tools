<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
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
    'brand_id', 'name', 'name_zh', 'slug', 'sku', 'short_description', 'short_description_zh', 'description', 'description_zh',
    'price', 'compare_at_price', 'sale_percent', 'sale_starts_at', 'sale_ends_at', 'quantity', 'weight', 'images',
    'is_active', 'is_featured', 'rating_avg', 'rating_count', 'meta_title', 'meta_title_zh', 'meta_description', 'meta_description_zh',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasLocalizedFields, HasSlug;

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
     * @return HasMany<ProductReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    /**
     * Recalculates the stored average from approved reviews.
     */
    public function refreshRating(): void
    {
        $approved = $this->reviews()->approved();

        $this->forceFill([
            'rating_count' => $approved->count(),
            'rating_avg' => $approved->avg('rating'),
        ])->saveQuietly();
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

        if ($useFullText && ! preg_match('/[\x{4e00}-\x{9fff}]/u', $term)) {
            // Boolean mode: every word required, prefix match ("shir" finds "shirt").
            $booleanTerm = implode(' ', array_map(fn (string $word) => "+{$word}*", $words));

            $query->whereFullText(['name', 'short_description', 'description'], $booleanTerm, ['mode' => 'boolean']);

            return;
        }

        foreach ($words as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';

            $query->where(fn (Builder $q) => $q
                ->where('name', 'like', $like)
                ->orWhere('name_zh', 'like', $like)
                ->orWhere('sku', 'like', $like)
                ->orWhere('short_description', 'like', $like)
                ->orWhere('short_description_zh', 'like', $like));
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

    /**
     * A limited-time sale is running right now.
     */
    public function saleIsActive(): bool
    {
        return $this->sale_percent > 0
            && ($this->sale_starts_at === null || $this->sale_starts_at->isPast())
            && ($this->sale_ends_at === null || $this->sale_ends_at->isFuture());
    }

    /**
     * Applies the running sale, if any, to a price in cents.
     */
    public function applySale(int $cents): int
    {
        return $this->saleIsActive()
            ? (int) round($cents * (100 - min(100, $this->sale_percent)) / 100)
            : $cents;
    }

    /**
     * The price customers pay now, in cents.
     */
    public function currentPrice(): int
    {
        return $this->applySale($this->price);
    }

    /**
     * The crossed-out "was" price, or null when the product is not discounted.
     */
    public function wasPrice(): ?int
    {
        $was = max($this->price, $this->compare_at_price ?? 0);

        return $was > $this->currentPrice() ? $was : null;
    }

    public function formattedPrice(): string
    {
        return Money::format($this->currentPrice());
    }

    public function isOnSale(): bool
    {
        return $this->wasPrice() !== null;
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
            'sale_percent' => 'integer',
            'sale_starts_at' => 'datetime',
            'sale_ends_at' => 'datetime',
            'quantity' => 'integer',
            'weight' => 'integer',
            'rating_avg' => 'float',
            'rating_count' => 'integer',
        ];
    }
}
