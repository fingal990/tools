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
        'order_notification_email' => null,
        'low_stock_threshold' => '5',
        // Comma-separated codes from Currencies::SUPPORTED.
        'display_currencies' => 'EUR,GBP,JPY,KRW,SGD',
        // Google Analytics 4, e.g. G-ABC123. Empty: no analytics, no consent prompt.
        'ga4_measurement_id' => null,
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

    public function lowStockThreshold(): int
    {
        return max(0, (int) $this->get('low_stock_threshold'));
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
