<?php

namespace App\Support;

use App\Models\MediaFile;
use Illuminate\Support\Facades\Storage;

/**
 * Storefront layout settings from 店铺设置 (brand, header, footer, SEO, homepage, product center),
 * with the built-in defaults used when a setting is empty.
 */
class SiteLayout
{
    /**
     * Title separator key => text between page title and store name.
     */
    public const SEPARATORS = ['pipe' => ' | ', 'dash' => ' - ', 'endash' => ' – ', 'dot' => ' · '];

    /**
     * Homepage sections that can be switched off: key => admin label.
     */
    public const HOME_SECTIONS = [
        'featured' => '精选商品',
        'recent' => '最近浏览',
        'new' => '新品上架',
        'projects' => '工程案例（首页推荐的案例）',
        'blog' => '最新博客文章',
    ];

    /**
     * Social network key => name. Setting keys are social_{key}.
     */
    public const SOCIAL = [
        'facebook' => 'Facebook',
        'linkedin' => 'LinkedIn',
        'youtube' => 'YouTube',
        'instagram' => 'Instagram',
        'tiktok' => 'TikTok',
        'x' => 'X (Twitter)',
    ];

    public const FEATURE_COUNT = 4;

    /**
     * Footer column key => default English title.
     */
    public const FOOTER_TITLES = ['service' => 'Customer service', 'company' => 'Company', 'legal' => 'Legal'];

    public function __construct(private StoreSettings $settings) {}

    public function storeName(): string
    {
        return $this->settings->get('store_name') ?: (string) config('app.name');
    }

    public function mediaUrl(?string $path): ?string
    {
        return filled($path) ? Storage::disk(MediaFile::DISK)->url($path) : null;
    }

    public function logoUrl(): ?string
    {
        return $this->mediaUrl($this->settings->get('site_logo'));
    }

    public function faviconUrl(): ?string
    {
        return $this->mediaUrl($this->settings->get('site_favicon'));
    }

    public function tagline(): ?string
    {
        return $this->settings->get('site_tagline') ?: null;
    }

    public function showsSearch(): bool
    {
        return $this->settings->get('header_show_search') !== '0';
    }

    public function showsCurrency(): bool
    {
        return $this->settings->get('header_show_currency') !== '0';
    }

    /**
     * "Page title | Store name", with the separator chosen in the SEO settings.
     */
    public function title(?string $title, bool $full = false): string
    {
        if ($title && $full) {
            return $title;
        }

        $separator = self::SEPARATORS[$this->settings->get('seo_title_separator')] ?? self::SEPARATORS['pipe'];

        return ($title ? $title.$separator : '').config('app.name');
    }

    public function defaultShareImage(): ?string
    {
        return $this->mediaUrl($this->settings->get('seo_default_image'));
    }

    /**
     * Whole site kept out of search engines (staging sites).
     */
    public function noindex(): bool
    {
        return $this->settings->flag('seo_noindex');
    }

    public function googleVerification(): ?string
    {
        return $this->settings->get('google_site_verification') ?: null;
    }

    public function bingVerification(): ?string
    {
        return $this->settings->get('bing_site_verification') ?: null;
    }

    public function footerAbout(): ?string
    {
        return $this->settings->get('footer_about') ?: null;
    }

    public function footerTitle(string $group): string
    {
        return $this->settings->get("footer_title_{$group}") ?: __(self::FOOTER_TITLES[$group] ?? $group);
    }

    public function showsContact(): bool
    {
        return $this->settings->get('footer_show_contact') !== '0';
    }

    /**
     * Filled-in social links: key => [name, url].
     *
     * @return array<string, array{name: string, url: string}>
     */
    public function socialLinks(): array
    {
        $links = [];

        foreach (self::SOCIAL as $key => $name) {
            if ($url = $this->settings->get("social_{$key}")) {
                $links[$key] = ['name' => $name, 'url' => $url];
            }
        }

        return $links;
    }

    public function copyright(): string
    {
        $store = (string) config('app.name');

        if ($custom = $this->settings->get('footer_copyright')) {
            return strtr($custom, ['{year}' => date('Y'), '{store}' => $store]);
        }

        // "Acme Co., Ltd." must not end up as "Acme Co., Ltd.. All rights reserved."
        return '© '.date('Y').' '.rtrim($store, '.').'. '.__('All rights reserved.');
    }

    /**
     * Default homepage banner (shown when there are no carousel slides).
     *
     * @return array{badge: string, title: string, subtitle: string, button_text: string, button_link: string, image: string|null}
     */
    public function homeHero(): array
    {
        return [
            'badge' => $this->settings->get('home_hero_badge') ?: __('Next-Gen Hardware & Smart Solutions'),
            'title' => $this->settings->get('home_hero_title') ?: __('Welcome to :name', ['name' => config('app.name')]),
            'subtitle' => $this->settings->get('home_hero_subtitle') ?: __('Quality products, shipped worldwide.'),
            'button_text' => $this->settings->get('home_hero_button_text') ?: __('Explore Catalog'),
            'button_link' => $this->settings->get('home_hero_button_link') ?: '#new-arrivals',
            'image' => $this->mediaUrl($this->settings->get('home_hero_image')),
        ];
    }

    /**
     * The four built-in selling-point cards.
     *
     * @return list<array{label: string, title: string, text: string}>
     */
    public static function defaultFeatures(): array
    {
        return [
            ['label' => '01 · LOGISTICS', 'title' => 'Global Express Shipping', 'text' => 'Fast dispatch to 100+ countries with full tracking'],
            ['label' => '02 · RELIABILITY', 'title' => 'Industrial Grade Quality', 'text' => 'Strict QC & multi-stage reliability testing'],
            ['label' => '03 · CHECKOUT', 'title' => 'Secure Multi-Currency', 'text' => 'Encrypted checkout with Stripe & PayPal'],
            ['label' => '04 · SUPPORT', 'title' => '24/7 Technical Support', 'text' => 'Dedicated after-sales & warranty service'],
        ];
    }

    /**
     * Saved cards for the admin form: always FEATURE_COUNT rows.
     *
     * @return list<array{label: string, title: string, text: string}>
     */
    public function featureRows(): array
    {
        $saved = $this->settings->isStored('home_features')
            ? (json_decode((string) $this->settings->get('home_features'), true) ?: [])
            : self::defaultFeatures();

        $rows = [];

        for ($i = 0; $i < self::FEATURE_COUNT; $i++) {
            $rows[] = [
                'label' => (string) ($saved[$i]['label'] ?? ''),
                'title' => (string) ($saved[$i]['title'] ?? ''),
                'text' => (string) ($saved[$i]['text'] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * Cards shown on the homepage: rows without a title are left out.
     * Never saved: the built-in cards (translated).
     *
     * @return list<array{label: string, title: string, text: string}>
     */
    public function features(): array
    {
        if (! $this->settings->isStored('home_features')) {
            return array_map(fn (array $card) => [
                'label' => $card['label'],
                'title' => __($card['title']),
                'text' => __($card['text']),
            ], self::defaultFeatures());
        }

        return array_values(array_filter($this->featureRows(), fn (array $card) => trim($card['title']) !== ''));
    }

    /**
     * @return list<string>
     */
    public function homeSections(): array
    {
        return array_values(array_intersect(
            explode(',', (string) $this->settings->get('home_sections')),
            array_keys(self::HOME_SECTIONS),
        ));
    }

    public function showsSection(string $key): bool
    {
        return in_array($key, $this->homeSections(), true);
    }

    /**
     * Header of the /products page.
     *
     * @return array{title: string, subtitle: string|null, image: string|null, button_text: string|null, button_link: string|null}
     */
    public function productsHero(): array
    {
        return [
            'title' => $this->settings->get('products_hero_title') ?: __('Products'),
            'subtitle' => $this->settings->get('products_hero_subtitle') ?: null,
            'image' => $this->mediaUrl($this->settings->get('products_hero_image')),
            'button_text' => $this->settings->get('products_hero_button_text') ?: null,
            'button_link' => $this->settings->get('products_hero_button_link') ?: null,
        ];
    }
}
