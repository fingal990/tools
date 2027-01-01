<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use PDOException;

/**
 * Store settings edited in the admin panel (Settings → Store settings).
 *
 * Secrets such as payment keys stay in .env on purpose: they should not be
 * readable by everyone with database or admin access.
 */
class StoreSettings
{
    public const CACHE_KEY = 'store-settings';

    /**
     * Setting key => default value.
     */
    public const DEFAULTS = [
        'store_name' => null,
        'contact_email' => null,
        'phone' => null,
        'address' => null,
        // Staff notification addresses, one per line (App\Support\Notifications).
        'order_notification_email' => null,
        'lead_notification_emails' => null,
        'low_stock_threshold' => '5',
        // Comma-separated codes from Currencies::SUPPORTED.
        'display_currencies' => 'EUR,GBP,JPY,KRW,SGD',
        // Google Analytics 4, e.g. G-ABC123. Empty: no analytics, no consent prompt.
        'ga4_measurement_id' => null,

        // Homepage SEO (TDK). Empty: store name and default description.
        'home_meta_title' => null,
        'home_meta_keywords' => null,
        'home_meta_description' => null,

        // Online quotation: cabinet count rounding ("nearest" or "up") and PDF texts.
        'quote_rounding' => 'nearest',
        'quote_validity_days' => '15',
        'quote_logo' => null,
        'quote_slogan' => null,
        'quote_price_term' => null,
        'quote_payment_term' => null,
        'quote_lead_time' => null,
        'quote_warranty' => null,
        // One "Label: value" per line, e.g. "SWIFT/BIC Code: CHASHKHH".
        'quote_bank_info' => null,
        // Proforma invoice seller block: registered company name (English) and VAT / tax ID. Empty name = store name.
        'company_legal_name' => null,
        'company_tax_id' => null,

        // Floating customer service buttons. chat_provider: none, tawk or crisp.
        'whatsapp_number' => null,
        'whatsapp_greeting' => null,
        'wechat_id' => null,
        'wechat_qr' => null,
        'chat_provider' => 'none',
        'chat_property_id' => null,
        'chat_widget_id' => null,

        // Brand: header logo, browser tab icon, short line under the store name.
        'site_logo' => null,
        'site_favicon' => null,
        'site_tagline' => null,

        // Header switches ("1" / "0").
        'header_show_search' => '1',
        'header_show_currency' => '1',

        // Footer. Column titles empty: "Customer service", "Company", "Legal".
        // Copyright supports {year} and {store}.
        'footer_about' => null,
        'footer_title_service' => null,
        'footer_title_company' => null,
        'footer_title_legal' => null,
        'footer_show_contact' => '1',
        'social_facebook' => null,
        'social_linkedin' => null,
        'social_youtube' => null,
        'social_instagram' => null,
        'social_tiktok' => null,
        'social_x' => null,
        'footer_copyright' => null,

        // SEO. Separator key from SiteLayout::SEPARATORS; seo_noindex "1" keeps search engines out.
        'seo_title_separator' => 'pipe',
        'seo_default_image' => null,
        'google_site_verification' => null,
        'bing_site_verification' => null,
        'seo_noindex' => '0',

        // Homepage layout. Empty hero texts fall back to the built-in English copy.
        // home_features: JSON list of {label, title, text}; not saved yet = the built-in four cards.
        // home_sections: comma-separated keys from SiteLayout::HOME_SECTIONS.
        'home_hero_badge' => null,
        'home_hero_title' => null,
        'home_hero_subtitle' => null,
        'home_hero_button_text' => null,
        'home_hero_button_link' => null,
        'home_hero_image' => null,
        'home_features' => null,
        'home_sections' => 'featured,recent,new,projects,blog',

        // Product center page (/products).
        'products_hero_title' => null,
        'products_hero_subtitle' => null,
        'products_hero_image' => null,
        'products_hero_button_text' => null,
        'products_hero_button_link' => null,
        'products_meta_title' => null,
        'products_meta_keywords' => null,
        'products_meta_description' => null,
    ];

    /**
     * @var array<string, string|null>|null
     */
    private ?array $values = null;

    /**
     * @return array<string, string|null>
     */
    public function all(): array
    {
        return $this->values ??= [...self::DEFAULTS, ...$this->stored()];
    }

    public function get(string $key): ?string
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * A "1" / "0" switch.
     */
    public function flag(string $key): bool
    {
        return $this->get($key) === '1';
    }

    /**
     * Setting was saved at least once (even as empty), as opposed to never touched.
     */
    public function isStored(string $key): bool
    {
        return array_key_exists($key, $this->stored());
    }

    public function lowStockThreshold(): int
    {
        return max(0, (int) $this->get('low_stock_threshold'));
    }

    /**
     * Cabinet counts round up (cover the whole wall) instead of to the nearest whole cabinet.
     */
    public function quoteRoundsUp(): bool
    {
        return $this->get('quote_rounding') === 'up';
    }

    /**
     * Bank details for the quotation PDF: "Label: value" lines.
     *
     * @return list<array{label: string, value: string}>
     */
    public function bankInfo(): array
    {
        $rows = [];

        foreach (preg_split('/\R/', (string) $this->get('quote_bank_info')) ?: [] as $line) {
            [$label, $value] = array_pad(array_map('trim', explode(':', $line, 2)), 2, '');

            if ($label !== '' || $value !== '') {
                $rows[] = ['label' => $label, 'value' => $value];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => filled($value) ? (string) $value : null]);
        }

        Cache::forget(self::CACHE_KEY);
        $this->values = null;
        $this->applyToConfig();
    }

    /**
     * Lets saved settings override the .env values used across the app.
     */
    public function applyToConfig(): void
    {
        $settings = $this->all();

        if (filled($settings['store_name'])) {
            config(['app.name' => $settings['store_name'], 'mail.from.name' => $settings['store_name']]);
        }

        if (filled($settings['order_notification_email'])) {
            config(['shop.order_notification_email' => $settings['order_notification_email']]);
        }
    }

    /**
     * @return array<string, string|null>
     */
    private function stored(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()->pluck('value', 'key')->all());
        } catch (QueryException|PDOException) {
            // No database yet, e.g. during `composer install` or before the first migration.
            return [];
        }
    }
}
