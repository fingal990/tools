<?php

namespace App\Support\Stats;

use App\Models\StatEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns one day of stat_events into daily totals (the rows of stat_daily). Used by
 * `php artisan stats:rollup` for finished days and by the report for days that have not been
 * rolled up yet (today). Only COUNT and COUNT(DISTINCT) over stored columns, so the same SQL
 * runs on MySQL and SQLite.
 *
 * Rows (metric, dimension, key → count, visitors):
 *   traffic  ''           page views, unique visitors (any activity)
 *   traffic  country / device / browser / path      page views and visitors per value
 *   visits   ''           visits (first page of a visit) and visitors who started one
 *   visits   source / source_name ("search|Google") / campaign / entry (landing page path)
 *   <type>   ''           e.g. product_view: events and visitors
 *   <type>   subject      per product / category / post / project / page ID
 *   <type>   product      quote steps per cabinet (product ID)
 *   <type>   country      quote steps per visitor country
 *   search   term / zero  search terms, and terms that found nothing
 *   rollup   ''           marker: the day has been rolled up (count = number of events)
 */
class StatsAggregator
{
    public const ROLLUP = 'rollup';

    /**
     * Most keys kept per day for open-ended lists (paths, search terms, referrers).
     */
    public const TOP_KEYS = 500;

    private const SUBJECT_TYPES = ['product', 'category', 'post', 'project', 'page'];

    /**
     * @return list<array{metric: string, dimension: string, key: string, count: int, visitors: int}>
     */
    public function forDay(string $day): array
    {
        $rows = [];
        $add = function (string $metric, string $dimension, mixed $key, mixed $count, mixed $visitors) use (&$rows): void {
            $key = Str::limit((string) $key, 191, '');
            $id = $metric."\0".$dimension."\0".$key;

            // Keys shortened to 191 characters can meet; add them up.
            $rows[$id] = [
                'metric' => $metric,
                'dimension' => $dimension,
                'key' => $key,
                'count' => (int) $count + ($rows[$id]['count'] ?? 0),
                'visitors' => (int) $visitors + ($rows[$id]['visitors'] ?? 0),
            ];
        };

        $events = fn (): Builder => StatEvent::query()->where('day', $day);
        $pages = fn (): Builder => $events()->whereIn('type', Stats::PAGE_TYPES);
        $totals = 'count(*) as c, count(distinct visitor) as v';

        $byType = $events()->selectRaw("type, {$totals}")->groupBy('type')->get();

        if ($byType->isEmpty()) {
            return [];
        }

        foreach ($byType as $row) {
            $add($row->type, '', '', $row->c, $row->v);
        }

        $all = $events()->selectRaw($totals)->first();
        $add('traffic', '', '', $byType->whereIn('type', Stats::PAGE_TYPES)->sum('c'), $all->v);

        foreach (['country', 'device', 'browser'] as $column) {
            foreach ($pages()->selectRaw("{$column} as k, {$totals}")->groupBy($column)->get() as $row) {
                $add('traffic', $column, $row->k ?? '', $row->c, $row->v);
            }
        }

        foreach ($this->top($pages()->selectRaw("path as k, {$totals}")->groupBy('path')) as $row) {
            $add('traffic', 'path', $row->k, $row->c, $row->v);
        }

        $entries = fn (): Builder => $events()->where('is_entry', true);
        $visits = $entries()->selectRaw($totals)->first();

        if ((int) $visits->c > 0) {
            $add('visits', '', '', $visits->c, $visits->v);

            foreach ($entries()->selectRaw("source as k, {$totals}")->groupBy('source')->get() as $row) {
                $add('visits', 'source', $row->k, $row->c, $row->v);
            }

            foreach ($this->top($entries()->whereNotNull('source_name')->selectRaw("source, source_name, {$totals}")->groupBy('source', 'source_name')) as $row) {
                $add('visits', 'source_name', $row->source.'|'.$row->source_name, $row->c, $row->v);
            }

            foreach ($this->top($entries()->whereNotNull('campaign')->selectRaw("campaign as k, {$totals}")->groupBy('campaign')) as $row) {
                $add('visits', 'campaign', $row->k, $row->c, $row->v);
            }

            foreach ($this->top($entries()->whereIn('type', Stats::PAGE_TYPES)->selectRaw("path as k, {$totals}")->groupBy('path')) as $row) {
                $add('visits', 'entry', $row->k, $row->c, $row->v);
            }
        }

        $subjects = $events()
            ->whereIn('subject_type', self::SUBJECT_TYPES)
            ->whereIn('type', Stats::PAGE_TYPES)
            ->whereNotNull('subject_id')
            ->selectRaw("type, subject_id as k, {$totals}")
            ->groupBy('type', 'subject_id')
            ->get();

        foreach ($subjects as $row) {
            $add($row->type, 'subject', $row->k, $row->c, $row->v);
        }

        $quoteTypes = ['quote_open', ...Stats::ACTION_TYPES];

        foreach ($events()->whereIn('type', $quoteTypes)->whereNotNull('product_id')->selectRaw("type, product_id as k, {$totals}")->groupBy('type', 'product_id')->get() as $row) {
            $add($row->type, 'product', $row->k, $row->c, $row->v);
        }

        foreach ($events()->whereIn('type', $quoteTypes)->selectRaw("type, country as k, {$totals}")->groupBy('type', 'country')->get() as $row) {
            $add($row->type, 'country', $row->k ?? '', $row->c, $row->v);
        }

        $searches = fn (): Builder => $events()->where('type', 'search')->whereNotNull('term');

        foreach ($this->top($searches()->selectRaw("term as k, {$totals}")->groupBy('term')) as $row) {
            $add('search', 'term', $row->k, $row->c, $row->v);
        }

        foreach ($this->top($searches()->where('results', 0)->selectRaw("term as k, {$totals}")->groupBy('term')) as $row) {
            $add('search', 'zero', $row->k, $row->c, $row->v);
        }

        return array_values($rows);
    }

    /**
     * Writes the totals of a finished day (replacing earlier ones) and marks it as rolled up.
     * Days without events are left alone, so totals survive after their events were pruned.
     *
     * @return int number of events rolled up
     */
    public function rollup(string $day): int
    {
        $rows = $this->forDay($day);

        if ($rows === []) {
            return 0;
        }

        $events = (int) collect($rows)->where('dimension', '')->whereIn('metric', [...Stats::PAGE_TYPES, ...Stats::ACTION_TYPES])->sum('count');

        DB::transaction(function () use ($day, $rows, $events): void {
            DB::table('stat_daily')->where('day', $day)->delete();

            $rows[] = ['metric' => self::ROLLUP, 'dimension' => '', 'key' => '', 'count' => $events, 'visitors' => 0];

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('stat_daily')->insert(array_map(fn (array $row) => ['day' => $day] + $row, $chunk));
            }
        });

        return $events;
    }

    /**
     * The biggest groups first, at most TOP_KEYS.
     *
     * @return iterable<object>
     */
    private function top(Builder $query): iterable
    {
        return $query->orderByDesc('c')->limit(self::TOP_KEYS)->toBase()->get();
    }
}
