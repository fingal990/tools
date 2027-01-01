<?php

namespace App\Models;

use App\Enums\StockStatus;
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
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'brand_id', 'spec_template_id', 'name', 'name_zh', 'slug', 'sku', 'short_description', 'short_description_zh', 'description', 'description_zh',
    'price', 'compare_at_price', 'sale_percent', 'sale_starts_at', 'sale_ends_at', 'quantity', 'stock_status', 'lead_time', 'weight', 'images', 'image_alts',
    'is_active', 'is_featured', 'setup_step', 'rating_avg', 'rating_count', 'meta_title', 'meta_title_zh', 'meta_keywords', 'meta_keywords_zh', 'meta_description', 'meta_description_zh',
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
     * SKU: letters, digits and - _ . / (no spaces), at most SKU_MAX characters. Required in the admin forms and CSV.
     */
    public const SKU_PATTERN = '/^[A-Za-z0-9._\/-]+$/';

    public const SKU_MAX = 64;

    public const SKU_FORMAT_MESSAGE = 'SKU 只能包含英文字母、数字和 - _ . /，不能有空格或中文。';

    /**
     * Another product already uses this SKU (case-insensitive).
     */
    public static function skuTaken(string $sku, ?int $ignoreId = null): bool
    {
        return static::query()
            ->whereRaw('lower(sku) = ?', [mb_strtolower(trim($sku))])
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists();
    }

    /**
     * A free SKU for a copy: "SKU-COPY", then "SKU-COPY-2", "SKU-COPY-3"… (shortened to fit SKU_MAX).
     */
    public static function copySku(string $sku): string
    {
        for ($n = 1; ; $n++) {
            $suffix = $n === 1 ? '-COPY' : "-COPY-{$n}";
            $candidate = mb_substr($sku, 0, self::SKU_MAX - mb_strlen($suffix)).$suffix;

            if (! static::skuTaken($candidate)) {
                return $candidate;
            }
        }
    }

    public function missingSku(): bool
    {
        return blank($this->sku);
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeMissingSku(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('sku')->orWhere('sku', ''));
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * 前台显示的品牌：品牌在后台关掉「在前台显示」时不显示（商品页的品牌名和结构化数据）。
     */
    public function shownBrand(): ?Brand
    {
        return $this->brand?->is_active ? $this->brand : null;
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
     * Volume prices, lowest quantity first.
     *
     * @return HasMany<ProductPriceTier, $this>
     */
    public function priceTiers(): HasMany
    {
        return $this->hasMany(ProductPriceTier::class)->orderBy('min_quantity');
    }

    /**
     * Quotation bill of materials of a cabinet (power supplies, cards, cables...).
     *
     * @return HasMany<QuoteComponent, $this>
     */
    public function quoteComponents(): HasMany
    {
        return $this->hasMany(QuoteComponent::class)->orderBy('sort_order');
    }

    /**
     * LED display parameters.
     *
     * @return HasOne<ProductSpec, $this>
     */
    public function spec(): HasOne
    {
        return $this->hasOne(ProductSpec::class);
    }

    /**
     * Parameter template: which parameters the product has and which admin sections it uses.
     *
     * @return BelongsTo<SpecTemplate, $this>
     */
    public function specTemplate(): BelongsTo
    {
        return $this->belongsTo(SpecTemplate::class);
    }

    /**
     * Values of the template parameters.
     *
     * @return HasMany<ProductSpecValue, $this>
     */
    public function specValues(): HasMany
    {
        return $this->hasMany(ProductSpecValue::class);
    }

    /**
     * The admin edit page shows the LED core parameters (no template: every section, as before templates).
     */
    public function usesLedSpecs(): bool
    {
        return $this->specTemplate === null || $this->specTemplate->uses_led_specs;
    }

    public function usesQuoteComponents(): bool
    {
        return $this->specTemplate === null || $this->specTemplate->uses_quote_components;
    }

    /**
     * Specification table: the LED core parameters, the template parameters (in template order, numbers
     * with their unit), then the extra rows. Empty values are skipped.
     *
     * $context: 'page' (product page and structured data), 'compare' (only template parameters shown
     * in compare) or 'pdf' (quotation snapshot; English labels).
     * Eager load spec, specTemplate.fields and specValues for lists.
     *
     * @return list<array{label: string, value: string}>
     */
    public function specRows(string $context = 'page'): array
    {
        $templateRows = [];

        if ($this->specTemplate) {
            $values = $this->specValues->pluck('value', 'spec_template_field_id');

            foreach ($this->specTemplate->fields as $field) {
                if ($context === 'compare' && ! $field->show_in_compare) {
                    continue;
                }

                $value = $field->display($values->get($field->id));

                if ($value !== null) {
                    $templateRows[] = ['label' => $context === 'pdf' ? (string) $field->label : (string) $field->localized('label'), 'value' => $value];
                }
            }
        }

        return [...($this->spec?->coreRows() ?? []), ...$templateRows, ...($this->spec?->extraRows() ?? [])];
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

    /**
     * Alt text of the image at $index: the text set in the admin, otherwise the product name.
     */
    public function imageAlt(int $index = 0): string
    {
        $alt = trim((string) (($this->image_alts ?? [])[$index] ?? ''));

        if ($alt !== '') {
            return $alt;
        }

        return $this->localized('name').($index > 0 ? ' image '.($index + 1) : '');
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
     * Volume price (cents, before any sale) for buying $quantity units, or
     * null when no tier applies.
     */
    public function tierPriceFor(int $quantity): ?int
    {
        return $this->priceTiers
            ->filter(fn (ProductPriceTier $tier) => $tier->min_quantity <= $quantity)
            ->sortByDesc('min_quantity')
            ->first()?->price;
    }

    /**
     * Unit price in cents for $quantity units, with the running sale applied.
     * A variant with its own price keeps it; otherwise the volume price applies.
     */
    public function unitPriceFor(int $quantity, ?ProductVariant $variant = null): int
    {
        if ($variant && $variant->price !== null) {
            return $this->applySale($variant->price);
        }

        return $this->applySale($this->tierPriceFor($quantity) ?? $this->price);
    }

    /**
     * Volume price table for the product page: [from quantity, to quantity or null, unit price after sale].
     *
     * @return list<array{from: int, to: int|null, price: int}>
     */
    public function tierTable(): array
    {
        $tiers = $this->priceTiers->sortBy('min_quantity')->values();

        if ($tiers->isEmpty()) {
            return [];
        }

        $rows = [];

        // Below the first tier the normal price applies.
        if ($tiers[0]->min_quantity > 1) {
            $rows[] = ['from' => 1, 'to' => $tiers[0]->min_quantity - 1, 'price' => $this->currentPrice()];
        }

        foreach ($tiers as $index => $tier) {
            $next = $tiers[$index + 1] ?? null;
            $rows[] = ['from' => $tier->min_quantity, 'to' => $next ? $next->min_quantity - 1 : null, 'price' => $this->applySale($tier->price)];
        }

        return $rows;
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

    /**
     * Sold from stock: quantities are checked and reduced by orders.
     * Made-to-order products can be bought in any quantity.
     */
    public function tracksStock(): bool
    {
        return $this->stock_status !== StockStatus::MadeToOrder;
    }

    public function inStock(): bool
    {
        return ! $this->tracksStock() || $this->stock() > 0;
    }

    /**
     * A variant can be chosen: made to order, or units left.
     */
    public function variantAvailable(ProductVariant $variant): bool
    {
        return ! $this->tracksStock() || $variant->quantity > 0;
    }

    public function availabilityLabel(): string
    {
        if (! $this->tracksStock()) {
            return 'Made to order'.($this->lead_time ? ' · '.$this->lead_time : '');
        }

        return $this->inStock() ? 'In stock' : 'Out of stock';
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
            'image_alts' => 'array',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'setup_step' => 'integer',
            'price' => 'integer',
            'compare_at_price' => 'integer',
            'sale_percent' => 'integer',
            'sale_starts_at' => 'datetime',
            'sale_ends_at' => 'datetime',
            'quantity' => 'integer',
            'stock_status' => StockStatus::class,
            'weight' => 'integer',
            'rating_avg' => 'float',
            'rating_count' => 'integer',
        ];
    }
}
