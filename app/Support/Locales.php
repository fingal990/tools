<?php

namespace App\Support;

use App\Http\Middleware\SetStorefrontLocale;

/**
 * Storefront languages switched on in config('shop.storefront_locales').
 *
 * Chinese content columns (`*_zh`) and HasLocalizedFields stay in place even
 * when only English is on, so Chinese can be switched back on with one env
 * change: STOREFRONT_LOCALES=en,zh_CN.
 */
final class Locales
{
    /**
     * @return list<string> enabled locales, always starting with the default one
     */
    public static function storefront(): array
    {
        $configured = config('shop.storefront_locales', ['en']);
        $configured = is_string($configured) ? explode(',', $configured) : (array) $configured;

        $enabled = array_values(array_intersect(
            SetStorefrontLocale::SUPPORTED_LOCALES,
            array_map(fn ($locale) => trim((string) $locale), $configured),
        ));

        return $enabled === [] ? ['en'] : $enabled;
    }

    public static function isEnabled(string $locale): bool
    {
        return in_array($locale, self::storefront(), true);
    }

    /**
     * More than one language: the storefront shows a language switcher.
     */
    public static function switchable(): bool
    {
        return count(self::storefront()) > 1;
    }

    /**
     * Chinese storefront is on: admin forms show the Chinese input fields.
     */
    public static function chineseEnabled(): bool
    {
        return self::isEnabled('zh_CN');
    }
}
