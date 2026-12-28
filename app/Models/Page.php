<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use App\Models\Concerns\HasSlug;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Information pages such as the privacy policy and terms of service.
 */
#[Fillable(['title', 'title_zh', 'slug', 'content', 'content_zh', 'meta_description', 'meta_description_zh', 'is_published', 'show_in_footer', 'sort_order'])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, HasLocalizedFields, HasSlug;

    public const FOOTER_CACHE_KEY = 'storefront.footer-pages';

    public const PRIVACY = 'privacy-policy';

    public const TERMS = 'terms-of-service';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::FOOTER_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::FOOTER_CACHE_KEY));
    }

    protected function slugSource(): string
    {
        return 'title';
    }

    /**
     * @param  Builder<Page>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    /**
     * URL of a published page, or null when it does not exist.
     */
    public static function urlFor(string $slug): ?string
    {
        return static::query()->published()->where('slug', $slug)->exists()
            ? route('pages.show', $slug)
            : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'show_in_footer' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
