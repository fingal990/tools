<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use App\Models\Concerns\HasSlug;
use Database\Factories\ProjectCaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * An installed LED screen shown in the Projects section.
 */
#[Fillable([
    'title', 'title_zh', 'slug', 'location', 'country', 'year', 'application', 'screen_spec',
    'cover', 'images', 'image_alts', 'summary', 'summary_zh', 'content', 'content_zh',
    'meta_title', 'meta_title_zh', 'meta_keywords', 'meta_keywords_zh', 'meta_description', 'meta_description_zh',
    'is_featured', 'is_active', 'sort_order',
])]
class ProjectCase extends Model
{
    /** @use HasFactory<ProjectCaseFactory> */
    use HasFactory, HasLocalizedFields, HasSlug;

    public const MAX_IMAGES = 20;

    public const MAX_PRODUCTS = 8;

    /**
     * Suggested applications; any other value can be typed in the admin.
     */
    public const APPLICATIONS = ['Stage & Events', 'Retail & Shopping Mall', 'Advertising', 'Conference & Corporate', 'Broadcast & Studio', 'Sports & Stadium', 'Transportation', 'Church & Worship'];

    protected function slugSource(): string
    {
        return 'title';
    }

    /**
     * Products used in the project, in the order chosen in the admin.
     *
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'project_case_product')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }

    /**
     * @param  Builder<ProjectCase>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<ProjectCase>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderByDesc('year')->orderByDesc('id');
    }

    public function coverPath(): ?string
    {
        return $this->cover ?: (($this->images ?? [])[0] ?? null);
    }

    public function coverUrl(): ?string
    {
        $path = $this->coverPath();

        return $path ? Storage::disk('public')->url($path) : null;
    }

    /**
     * @return list<array{url: string, alt: string}>
     */
    public function gallery(): array
    {
        return array_values(array_map(fn (string $path, int $index) => [
            'url' => Storage::disk('public')->url($path),
            'alt' => $this->imageAlt($index),
        ], array_values($this->images ?? []), array_keys(array_values($this->images ?? []))));
    }

    public function imageAlt(int $index): string
    {
        $alt = trim((string) (($this->image_alts ?? [])[$index] ?? ''));

        return $alt !== '' ? $alt : $this->localized('title').' '.($index + 1);
    }

    /**
     * Summary for cards and meta descriptions: the summary, or the start of the content.
     */
    public function excerpt(int $limit = 160): string
    {
        $text = $this->localized('summary') ?: html_entity_decode(strip_tags((string) $this->localized('content')), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', (string) $text)), $limit);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'images' => 'array',
            'image_alts' => 'array',
            'year' => 'integer',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
