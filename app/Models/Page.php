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
 * 独立页面：关于我们、联系我们、配送说明、退货退款、支付方式、隐私政策等。
 * 可以显示在页脚的某一栏和顶部导航；联系我们模板会显示留言表单。
 */
#[Fillable([
    'title', 'title_zh', 'slug', 'content', 'content_zh', 'meta_description', 'meta_description_zh',
    'is_published', 'show_in_footer', 'footer_group', 'show_in_header', 'template', 'sort_order',
])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, HasLocalizedFields, HasSlug;

    public const FOOTER_CACHE_KEY = 'storefront.footer-pages';

    public const ABOUT = 'about-us';

    public const CONTACT = 'contact';

    public const SHIPPING = 'shipping-policy';

    public const RETURNS = 'returns-refunds';

    public const PAYMENT = 'payment-methods';

    public const PRIVACY = 'privacy-policy';

    public const TERMS = 'terms-of-service';

    /**
     * 页脚分栏 => 后台显示的名称。
     */
    public const FOOTER_GROUPS = [
        'service' => '客户服务',
        'company' => '关于我们',
        'legal' => '政策条款',
    ];

    /**
     * 页面模板 => 后台显示的名称。
     */
    public const TEMPLATES = [
        'default' => '普通页面',
        'contact' => '联系我们（带留言表单）',
    ];

    /**
     * 和数据库默认值一致，新建的模型实例也能直接读到。
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'footer_group' => 'service',
        'show_in_header' => false,
        'template' => 'default',
    ];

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

    public function isContact(): bool
    {
        return $this->template === 'contact';
    }

    public function footerGroupLabel(): string
    {
        return self::FOOTER_GROUPS[$this->footer_group] ?? self::FOOTER_GROUPS['service'];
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
            'show_in_header' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
