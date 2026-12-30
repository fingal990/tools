<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use App\Models\Concerns\HasSlug;
use Database\Factories\BlogPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * 博客文章。三种状态：
 * - 草稿：is_published = false
 * - 定时发布：is_published = true 且 published_at 在将来（到时间自动出现在前台，不需要定时任务）
 * - 已发布：is_published = true 且 published_at 已到
 *
 * @property Carbon|null $published_at
 */
#[Fillable([
    'blog_category_id', 'title', 'title_zh', 'slug', 'excerpt', 'excerpt_zh', 'content', 'content_zh',
    'cover_image', 'meta_title', 'meta_title_zh', 'meta_keywords', 'meta_keywords_zh', 'meta_description', 'meta_description_zh', 'is_published', 'published_at',
])]
class BlogPost extends Model
{
    /** @use HasFactory<BlogPostFactory> */
    use HasFactory, HasLocalizedFields, HasSlug;

    public const MAX_PRODUCTS = 8;

    protected static function booted(): void
    {
        // 发布时没填时间就是立即发布
        static::saving(function (self $post): void {
            if ($post->is_published && $post->published_at === null) {
                $post->published_at = now();
            }
        });
    }

    protected function slugSource(): string
    {
        return 'title';
    }

    /**
     * @return BelongsTo<BlogCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'blog_category_id');
    }

    /**
     * 文章底部的相关商品，按后台选择的顺序。
     *
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'blog_post_product')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }

    /**
     * 前台能看到的文章。
     *
     * @param  Builder<BlogPost>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true)->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /**
     * @param  Builder<BlogPost>  $query
     */
    public function scopeScheduled(Builder $query): void
    {
        $query->where('is_published', true)->where('published_at', '>', now());
    }

    /**
     * @param  Builder<BlogPost>  $query
     */
    public function scopeDrafts(Builder $query): void
    {
        $query->where('is_published', false);
    }

    /**
     * @return 'draft'|'scheduled'|'published'
     */
    public function status(): string
    {
        return match (true) {
            ! $this->is_published => 'draft',
            $this->published_at !== null && $this->published_at->isFuture() => 'scheduled',
            default => 'published',
        };
    }

    public function isPublic(): bool
    {
        return $this->status() === 'published';
    }

    public function statusLabel(): string
    {
        return ['draft' => '草稿', 'scheduled' => '定时发布', 'published' => '已发布'][$this->status()];
    }

    public function statusColor(): string
    {
        return ['draft' => 'gray', 'scheduled' => 'warning', 'published' => 'success'][$this->status()];
    }

    /**
     * 卡片和 SEO 用的摘要：没填摘要时取正文的纯文本。
     */
    public function summary(int $limit = 160): string
    {
        $excerpt = trim((string) $this->localized('excerpt'));

        if ($excerpt !== '') {
            return $excerpt;
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $this->localized('content')), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return Str::limit($text, $limit);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'view_count' => 'integer',
        ];
    }
}
