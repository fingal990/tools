<?php

namespace App\Support\Stats;

/**
 * Crawlers, link previews, monitors and scripts, by User-Agent. Shared by the blog view
 * counter and the visit statistics. An empty User-Agent counts as a bot.
 */
final class BotDetector
{
    public const PATTERN = '/bot|crawl|spider|slurp|facebookexternalhit|embedly|preview|headless|lighthouse|pingdom|monitor|curl|wget|python-requests|httpclient|scrapy|feedfetcher|mediapartners|phantomjs|puppeteer|playwright|selenium|go-http-client|okhttp|axios|node-fetch|libwww|guzzlehttp|java\/|python-urllib|ahrefs|semrush|bytespider|petalbot|baiduspider|validator|uptime|statuscake/i';

    public static function isBot(?string $userAgent): bool
    {
        $agent = trim((string) $userAgent);

        return $agent === '' || (bool) preg_match(self::PATTERN, $agent);
    }
}
