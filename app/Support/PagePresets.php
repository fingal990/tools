<?php

namespace App\Support;

use App\Models\Page;

/**
 * 常用独立页的模板：关于我们、联系我们、配送说明、退货退款、支付方式、隐私政策、服务条款。
 * 内容在 database/seeders/pages/{slug}.html（英文）和 {slug}.zh.html（中文）。
 * 只按网址别名补缺少的页面，已有页面从不覆盖。
 */
class PagePresets
{
    /**
     * 网址别名 => [英文标题, 中文标题, 页脚分栏, 模板]，顺序就是页脚里的排序。
     */
    public const PAGES = [
        Page::ABOUT => ['About Us', '关于我们', 'company', 'default'],
        Page::CONTACT => ['Contact Us', '联系我们', 'service', 'contact'],
        Page::SHIPPING => ['Shipping Policy', '配送说明', 'service', 'default'],
        Page::RETURNS => ['Returns & Refunds', '退货退款', 'service', 'default'],
        Page::PAYMENT => ['Payment Methods', '支付方式', 'service', 'default'],
        Page::PRIVACY => ['Privacy Policy', '隐私政策', 'legal', 'default'],
        Page::TERMS => ['Terms of Service', '服务条款', 'legal', 'default'],
    ];

    /**
     * 以前的「配送与退货」合并页面，现在拆成配送说明和退货退款。
     */
    public const LEGACY_SHIPPING_RETURNS = 'shipping-returns';

    /**
     * 还不存在的预设页面：网址别名 => 中文标题。
     *
     * @return array<string, string>
     */
    public static function missing(): array
    {
        $existing = Page::query()->whereIn('slug', array_keys(self::PAGES))->pluck('slug')->all();

        return collect(self::PAGES)
            ->except($existing)
            ->map(fn (array $preset) => $preset[1])
            ->all();
    }

    /**
     * 创建缺少的预设页面，返回创建的数量。
     *
     * @param  list<string>|null  $slugs  只创建这些（默认全部缺少的）
     * @param  bool  $published  后台一键生成时存为草稿，免得方括号里的占位文字直接公开
     */
    public static function create(?array $slugs = null, bool $published = true): int
    {
        $created = 0;
        $sort = 0;

        foreach (self::PAGES as $slug => [$title, $titleZh, $group, $template]) {
            $sort++;

            if ($slugs !== null && ! in_array($slug, $slugs, true)) {
                continue;
            }

            $page = Page::query()->firstOrCreate(['slug' => $slug], [
                'title' => $title,
                'title_zh' => $titleZh,
                'content' => self::content($slug),
                'content_zh' => self::content($slug, 'zh'),
                'is_published' => $published,
                'show_in_footer' => true,
                'footer_group' => $group,
                'show_in_header' => false,
                'template' => $template,
                'sort_order' => $sort,
            ]);

            if ($page->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    private static function content(string $slug, ?string $locale = null): ?string
    {
        $file = database_path('seeders/pages/'.$slug.($locale ? ".{$locale}" : '').'.html');

        return is_file($file) ? (string) file_get_contents($file) : null;
    }
}
