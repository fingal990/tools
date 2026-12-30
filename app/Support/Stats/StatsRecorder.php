<?php

namespace App\Support\Stats;

use App\Models\StatEvent;
use App\Models\StatOnlineVisitor;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Writes the anonymous visit statistics (工作台 → 访问统计).
 *
 * Controllers call record() for actions such as "downloaded a quotation PDF"; the events are
 * kept on the request and written by the RecordVisit middleware after the response has been
 * sent, together with the page view of the request itself. Nothing is written for bots,
 * signed-in admins and browser prefetches.
 */
class StatsRecorder
{
    public const QUEUE = 'stats.events';

    /**
     * Columns of stat_events a caller may set besides the type.
     */
    private const DATA_KEYS = ['subject_type', 'subject_id', 'product_id', 'term', 'results'];

    public function __construct(private readonly GeoIp $geoIp) {}

    /**
     * Whether this request is from a real visitor whose activity should be counted.
     */
    public static function countable(Request $request): bool
    {
        return ! BotDetector::isBot($request->userAgent())
            && ! self::isPrefetch($request)
            && ! auth('admin')->check();
    }

    /**
     * Queues an action of the current request. With $once the action counts only once per
     * visitor and day (e.g. "used the quote calculator", however many times they recalculate).
     *
     * @param  array{subject_type?: ?string, subject_id?: ?int, product_id?: ?int, term?: ?string, results?: ?int}  $data
     */
    public function record(Request $request, string $type, array $data = [], bool $once = false): void
    {
        if (! self::countable($request)) {
            return;
        }

        // A form request is a copy; RecordVisit::terminate() gets the original request.
        $target = app()->bound('request') ? app('request') : $request;

        $queued = (array) $target->attributes->get(self::QUEUE, []);
        $queued[] = ['type' => $type, 'once' => $once] + array_intersect_key($data, array_flip(self::DATA_KEYS));

        $target->attributes->set(self::QUEUE, $queued);
    }

    /**
     * Writes the queued actions and, when given, the page view of this request.
     *
     * @param  array{type: string, subject_type?: ?string, subject_id?: ?int, product_id?: ?int, term?: ?string, results?: ?int}|null  $page
     */
    public function flush(Request $request, ?array $page = null): void
    {
        $events = (array) $request->attributes->get(self::QUEUE, []);
        $request->attributes->remove(self::QUEUE);

        if ($page !== null && self::countable($request)) {
            array_unshift($events, $page + ['once' => false]);
        }

        if ($events === []) {
            return;
        }

        $now = Carbon::now()->startOfSecond();
        $day = Stats::day($now);
        $visitor = VisitorId::for($request, $now);
        $online = StatOnlineVisitor::query()->find($visitor);
        $detected = TrafficSource::detect($request);

        $newVisit = $online === null
            || $online->last_seen_at === null
            || $online->last_seen_at->lt($now->copy()->subMinutes(Stats::VISIT_TIMEOUT_MINUTES))
            || ($detected !== null && $detected['source'] !== TrafficSource::DIRECT
                && ($detected['source'] !== $online->source || $detected['source_name'] !== $online->source_name));

        // A new visit takes the source of its first request; links between pages keep it.
        $source = match (true) {
            ! $newVisit => ['source' => $online->source, 'source_name' => $online->source_name, 'referrer_host' => null, 'campaign' => null],
            $detected !== null => $detected,
            $online !== null => ['source' => $online->source, 'source_name' => $online->source_name, 'referrer_host' => null, 'campaign' => null],
            default => ['source' => TrafficSource::DIRECT, 'source_name' => null, 'referrer_host' => null, 'campaign' => null],
        };

        $common = [
            'occurred_at' => $now->toDateTimeString(),
            'day' => $day,
            'visitor' => $visitor,
            'path' => self::path($request),
            'route' => Str::limit((string) $request->route()?->getName(), 60, '') ?: null,
            'country' => $this->country($request),
            'device' => DeviceDetector::device($request->userAgent()),
            'browser' => DeviceDetector::browser($request->userAgent()),
        ];

        $rows = [];

        foreach ($events as $event) {
            if ($event['once'] && StatEvent::query()->where('day', $day)->where('visitor', $visitor)->where('type', $event['type'])->exists()) {
                continue;
            }

            $entry = $newVisit && $rows === [];

            $rows[] = $common + [
                'is_entry' => $entry,
                'type' => Str::limit($event['type'], 30, ''),
                'subject_type' => $event['subject_type'] ?? null,
                'subject_id' => $event['subject_id'] ?? null,
                'product_id' => $event['product_id'] ?? null,
                'source' => $source['source'],
                'source_name' => $source['source_name'] !== null ? Str::limit($source['source_name'], 60, '') : null,
                'referrer_host' => $entry ? $source['referrer_host'] : null,
                'campaign' => $entry ? $source['campaign'] : null,
                'term' => isset($event['term']) ? Str::limit(mb_scrub((string) $event['term'], 'UTF-8'), 100, '') : null,
                'results' => $event['results'] ?? null,
            ];
        }

        if ($rows === []) {
            return;
        }

        StatEvent::query()->insert($rows);

        StatOnlineVisitor::query()->upsert([[
            'visitor' => $visitor,
            'last_seen_at' => $now->toDateTimeString(),
            // AJAX actions keep the page the visitor is on
            'path' => $page !== null ? $common['path'] : ($online->path ?? $common['path']),
            'country' => $common['country'],
            'device' => $common['device'],
            'source' => $source['source'],
            'source_name' => $source['source_name'] !== null ? Str::limit($source['source_name'], 60, '') : null,
        ]], ['visitor'], ['last_seen_at', 'path', 'country', 'device', 'source', 'source_name']);
    }

    /**
     * Keeps an existing visitor "online" (the storefront pings while a page is open), without
     * counting a page view.
     */
    public function touch(Request $request): void
    {
        if (! self::countable($request)) {
            return;
        }

        StatOnlineVisitor::query()
            ->whereKey(VisitorId::for($request))
            ->update(['last_seen_at' => Carbon::now()->startOfSecond()->toDateTimeString()]);
    }

    /**
     * Path of the request without the query string, e.g. "/product/p3-indoor".
     */
    public static function path(Request $request): string
    {
        $route = $request->route();

        // Private links (quotations, orders, password resets) are kept as "/quotes/{quote}",
        // so the statistics never reveal a working link.
        if ($route instanceof Route
            && (in_array('token', $route->bindingFields(), true) || array_intersect($route->parameterNames(), ['token', 'hash']) !== [])) {
            return Str::limit('/'.trim((string) preg_replace('/\{(\w+):\w+\}/', '{$1}', $route->uri()), '/'), 255, '');
        }

        $path = trim(mb_scrub($request->decodedPath(), 'UTF-8'), '/');

        return Str::limit('/'.$path, 255, '');
    }

    private static function isPrefetch(Request $request): bool
    {
        foreach (['Purpose', 'Sec-Purpose', 'X-Purpose', 'X-Moz'] as $header) {
            $value = Str::lower((string) $request->headers->get($header, ''));

            if (str_contains($value, 'prefetch') || str_contains($value, 'preview')) {
                return true;
            }
        }

        return false;
    }

    private function country(Request $request): ?string
    {
        $ip = (string) $request->ip();

        if ($ip === '') {
            return null;
        }

        $code = $this->geoIp->country($ip);

        return is_string($code) && preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }
}
