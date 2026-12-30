<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use App\Models\Concerns\HasSlug;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * 独立页面：关于我们、联系我们、配送说明、退货退款、支付方式、隐私政策等。
 * 可以显示在页脚的某一栏和顶部导航；联系我们模板会显示留言表单。
 */
#[Fillable([
    'title', 'title_zh', 'slug', 'content', 'content_zh', 'meta_title', 'meta_title_zh', 'meta_keywords', 'meta_keywords_zh', 'meta_description', 'meta_description_zh',
    'is_published', 'show_in_footer', 'footer_group', 'show_in_header', 'template', 'sort_order',
])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, HasLocalizedFields, HasSlug;

    /**
     * 前台页脚、顶部导航和政策链接共用的缓存（所有已发布页面的标题和别名）。
     */
    public const MENU_CACHE_KEY = 'storefront.page-menus';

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
        static::saved(fn () => Cache::forget(self::MENU_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::MENU_CACHE_KEY));
    }

    /**
     * 前台用的页面菜单，一次查询、缓存一小时：
     * - footer：分栏 => 页面（只含打开「页脚显示」的，按 FOOTER_GROUPS 的顺序，空栏不出现）
     * - header：打开「顶部导航」的页面
     * - published：别名 => 页面（全部已发布页面，政策链接用）
     *
     * @return array{footer: array<string, Collection<int, Page>>, header: Collection<int, Page>, published: Collection<string, Page>}
     */
    public static function menus(): array
    {
        $rows = Cache::remember(self::MENU_CACHE_KEY, now()->addHour(), fn () => static::query()
            ->published()
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get(['id', 'title', 'title_zh', 'slug', 'show_in_footer', 'footer_group', 'show_in_header', 'template'])
            ->map(fn (self $page) => $page->getAttributes())
            ->all());

        $pages = static::hydrate($rows);
        $footer = [];

        foreach (array_keys(self::FOOTER_GROUPS) as $group) {
            $items = $pages->filter(fn (self $p) => $p->show_in_footer && $p->footer_group === $group)->values();

            if ($items->isNotEmpty()) {
                $footer[$group] = $items;
            }
        }

        return [
            'footer' => $footer,
            'header' => $pages->filter(fn (self $p) => $p->show_in_header)->values(),
            'published' => $pages->keyBy('slug'),
        ];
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
     * URL of a published page, or null when it does not exist. Uses the cached menus.
     */
    public static function urlFor(string $slug): ?string
    {
        return self::menus()['published']->has($slug) ? route('pages.show', $slug) : null;
    }

    /**
     * 商品页、结算页的政策链接：只含已发布的页面，按传入的顺序。
     *
     * @param  list<string>  $slugs
     * @return array<string, array{title: string, url: string}>
     */
    public static function policyLinks(array $slugs = [self::SHIPPING, self::RETURNS, self::PAYMENT]): array
    {
        $published = self::menus()['published'];
        $links = [];

        foreach ($slugs as $slug) {
            if ($page = $published->get($slug)) {
                $links[$slug] = ['title' => (string) $page->localized('title'), 'url' => route('pages.show', $slug)];
            }
        }

        return $links;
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
