<?php

namespace App\Support\Stats;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Shared constants of the visit statistics (工作台 → 访问统计).
 * Days, weeks and months are counted in config('shop.stats_timezone') (default Asia/Shanghai);
 * the rest of the site keeps app.timezone.
 */
final class Stats
{
    /**
     * Page views. "浏览量" is the sum of all of them.
     */
    public const PAGE_TYPES = ['page_view', 'product_view', 'category_view', 'post_view', 'project_view', 'search', 'quote_open'];

    /**
     * Quote calculator steps after opening the page (not page views).
     */
    public const ACTION_TYPES = ['quote_calculate', 'quote_create', 'quote_pdf', 'quote_inquiry', 'quote_cart'];

    /**
     * Visitors without activity for this long start a new visit; "online" means seen in the last 5 minutes.
     */
    public const VISIT_TIMEOUT_MINUTES = 30;

    public const ONLINE_MINUTES = 5;

    /**
     * Detailed events are kept this long; the daily totals forever.
     */
    public const KEEP_DAYS = 90;

    public static function timezone(): string
    {
        return (string) (config('shop.stats_timezone') ?: 'Asia/Shanghai');
    }

    /**
     * The statistics day (Y-m-d) of a moment.
     */
    public static function day(?CarbonInterface $at = null): string
    {
        return CarbonImmutable::instance($at ?? now())->setTimezone(self::timezone())->toDateString();
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone())->startOfDay();
    }

    /**
     * Start of a statistics day, as a UTC moment (for created_at comparisons).
     */
    public static function startOf(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, self::timezone())->startOfDay()->utc();
    }
}
