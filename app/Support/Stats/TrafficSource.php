<?php

namespace App\Support\Stats;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Where a visit came from: a campaign link (utm_*), a search engine, a social network,
 * another website, or nowhere (typed in / bookmark / app).
 */
final class TrafficSource
{
    public const DIRECT = 'direct';

    public const SEARCH = 'search';

    public const SOCIAL = 'social';

    public const REFERRAL = 'referral';

    public const CAMPAIGN = 'campaign';

    public const ALL = [self::DIRECT, self::SEARCH, self::SOCIAL, self::REFERRAL, self::CAMPAIGN];

    /**
     * Host patterns (without "www.") → display name. Matched against the end of the host,
     * so "google.co.uk" and "news.google.com" both count as Google.
     */
    private const SEARCH_ENGINES = [
        'Google' => '/(^|\.)google\.[a-z.]+$/',
        'Bing' => '/(^|\.)bing\.com$/',
        'Yahoo' => '/(^|\.)yahoo\.[a-z.]+$/',
        'Baidu' => '/(^|\.)baidu\.com$/',
        'Yandex' => '/(^|\.)yandex\.[a-z.]+$|(^|\.)ya\.ru$/',
        'DuckDuckGo' => '/(^|\.)duckduckgo\.com$/',
        'Ecosia' => '/(^|\.)ecosia\.org$/',
        'Brave' => '/(^|\.)search\.brave\.com$/',
        'Naver' => '/(^|\.)naver\.com$/',
        'Sogou' => '/(^|\.)sogou\.com$/',
        'Seznam' => '/(^|\.)seznam\.cz$/',
    ];

    private const SOCIAL_NETWORKS = [
        'Facebook' => '/(^|\.)(facebook\.com|fb\.com|fb\.me)$/',
        'Instagram' => '/(^|\.)instagram\.com$/',
        'LinkedIn' => '/(^|\.)(linkedin\.com|lnkd\.in)$/',
        'YouTube' => '/(^|\.)(youtube\.com|youtu\.be)$/',
        'X (Twitter)' => '/(^|\.)(t\.co|x\.com|twitter\.com)$/',
        'TikTok' => '/(^|\.)tiktok\.com$/',
        'WhatsApp' => '/(^|\.)(whatsapp\.com|wa\.me)$/',
        'Pinterest' => '/(^|\.)pinterest\.[a-z.]+$/',
        'Reddit' => '/(^|\.)reddit\.com$/',
        'VK' => '/(^|\.)vk\.com$/',
        'Telegram' => '/(^|\.)(telegram\.org|t\.me)$/',
    ];

    /**
     * Null when the request came from another page of this site.
     *
     * @return array{source: string, source_name: ?string, referrer_host: ?string, campaign: ?string}|null
     */
    public static function detect(Request $request): ?array
    {
        $utmSource = self::clean($request->query('utm_source'), 60);

        if ($utmSource !== null) {
            return [
                'source' => self::CAMPAIGN,
                'source_name' => $utmSource,
                'referrer_host' => self::referrerHost($request),
                'campaign' => self::clean($request->query('utm_campaign'), 100) ?? $utmSource,
            ];
        }

        $host = self::referrerHost($request);

        if ($host === null) {
            return ['source' => self::DIRECT, 'source_name' => null, 'referrer_host' => null, 'campaign' => null];
        }

        if (self::isInternal($host, $request)) {
            return null;
        }

        foreach (self::SEARCH_ENGINES as $name => $pattern) {
            if (preg_match($pattern, $host)) {
                return ['source' => self::SEARCH, 'source_name' => $name, 'referrer_host' => $host, 'campaign' => null];
            }
        }

        foreach (self::SOCIAL_NETWORKS as $name => $pattern) {
            if (preg_match($pattern, $host)) {
                return ['source' => self::SOCIAL, 'source_name' => $name, 'referrer_host' => $host, 'campaign' => null];
            }
        }

        return ['source' => self::REFERRAL, 'source_name' => Str::limit($host, 60, ''), 'referrer_host' => $host, 'campaign' => null];
    }

    /**
     * The referring host in lower case without "www.", or null without a usable Referer.
     */
    private static function referrerHost(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer', '');

        if ($referer === '') {
            return null;
        }

        $parts = parse_url($referer);
        $host = is_array($parts) ? ($parts['host'] ?? null) : null;

        // Only web pages: e.g. android-app://com.google.android.gm/ (the Gmail app) counts as direct.
        if (! is_string($host) || $host === '' || ! in_array(Str::lower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = Str::lower(rtrim(mb_scrub($host, 'UTF-8'), '.'));

        return Str::limit(preg_replace('/^www\./', '', $host) ?? $host, 120, '');
    }

    private static function isInternal(string $host, Request $request): bool
    {
        $own = array_filter([
            Str::lower($request->getHost()),
            Str::lower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
        ]);

        foreach ($own as $ownHost) {
            if ($host === preg_replace('/^www\./', '', $ownHost)) {
                return true;
            }
        }

        return false;
    }

    private static function clean(mixed $value, int $limit): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_scrub($value, 'UTF-8')) ?? '');

        return $value === '' ? null : Str::limit(Str::lower($value), $limit, '');
    }
}
