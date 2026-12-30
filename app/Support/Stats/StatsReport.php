<?php

namespace App\Support\Stats;

use App\Models\StatDaily;
use App\Models\StatEvent;
use App\Models\StatOnlineVisitor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Numbers for 工作台 → 访问统计. Finished days come from stat_daily (rolled up every night);
 * days that are not rolled up yet (today, or when the cron job did not run) are added up
 * from stat_events on the fly and cached for a minute.
 *
 * "visitors" over more than one day is the sum of the daily unique visitors: the anonymous
 * visitor number changes every day, so the same person on two days counts twice.
 */
class StatsReport
{
    /**
     * @var array<string, list<array{day: string, metric: string, dimension: string, key: string, count: int, visitors: int}>>
     */
    private array $live = [];

    public function __construct(private readonly StatsAggregator $aggregator) {}

    /**
     * @return array{count: int, visitors: int}
     */
    public function total(StatsPeriod $period, string $metric, string $dimension = '', ?string $key = null): array
    {
        $row = $this->daily($period, $metric, $dimension)
            ->when($key !== null, fn (Builder $q) => $q->where('key', $key))
            ->selectRaw('coalesce(sum('.self::wrap('count').'), 0) as c, coalesce(sum('.self::wrap('visitors').'), 0) as v')
            ->toBase()
            ->first();

        $total = ['count' => (int) ($row->c ?? 0), 'visitors' => (int) ($row->v ?? 0)];

        foreach ($this->liveRows($period) as $live) {
            if ($live['metric'] === $metric && $live['dimension'] === $dimension && ($key === null || $live['key'] === $key)) {
                $total['count'] += $live['count'];
                $total['visitors'] += $live['visitors'];
            }
        }

        return $total;
    }

    /**
     * Daily totals ('' dimension) of several metrics, grouped into the period's buckets.
     *
     * @param  list<string>  $metrics
     * @return array<string, array<string, array{count: int, visitors: int}>> metric => bucket key => totals
     */
    public function series(StatsPeriod $period, array $metrics): array
    {
        $empty = array_fill_keys(array_column($period->buckets(), 'key'), ['count' => 0, 'visitors' => 0]);
        $series = array_fill_keys($metrics, $empty);

        $rows = StatDaily::query()
            ->whereBetween('day', [$period->fromDay(), $period->toDay()])
            ->whereIn('metric', $metrics)
            ->where('dimension', '')
            ->selectRaw('day, metric, sum('.self::wrap('count').') as c, sum('.self::wrap('visitors').') as v')
            ->groupBy('day', 'metric')
            ->toBase()
            ->get()
            ->map(fn (object $row) => ['day' => substr((string) $row->day, 0, 10), 'metric' => $row->metric, 'count' => (int) $row->c, 'visitors' => (int) $row->v]);

        $live = collect($this->liveRows($period))->where('dimension', '')->whereIn('metric', $metrics);

        foreach ([...$rows, ...$live] as $row) {
            $bucket = $period->bucketOf($row['day']);

            if (isset($series[$row['metric']][$bucket])) {
                $series[$row['metric']][$bucket]['count'] += $row['count'];
                $series[$row['metric']][$bucket]['visitors'] += $row['visitors'];
            }
        }

        return $series;
    }

    /**
     * The keys of a dimension with the highest counts, or the given keys only.
     *
     * @param  list<string|int>|null  $keys
     * @return list<array{key: string, count: int, visitors: int}>
     */
    public function top(StatsPeriod $period, string $metric, string $dimension, int $limit = 20, ?array $keys = null): array
    {
        $keys = $keys !== null ? array_map('strval', $keys) : null;
        $live = collect($this->liveRows($period))
            ->where('metric', $metric)
            ->where('dimension', $dimension)
            ->when($keys !== null, fn (Collection $rows) => $rows->whereIn('key', $keys));

        $sums = fn (Builder $query) => $query
            ->selectRaw(self::wrap('key').' as k, sum('.self::wrap('count').') as c, sum('.self::wrap('visitors').') as v')
            ->groupBy('key');

        $stored = $keys !== null
            ? $sums($this->daily($period, $metric, $dimension)->whereIn('key', $keys))->toBase()->get()
            : $sums($this->daily($period, $metric, $dimension))->orderByDesc('c')->orderBy('key')->limit($limit)->toBase()->get()
                // a key in today's numbers can overtake the stored top list
                ->merge($live->isEmpty() ? [] : $sums($this->daily($period, $metric, $dimension)->whereIn('key', $live->pluck('key')->unique()->values()->all()))->toBase()->get());

        $totals = [];

        foreach ($stored as $row) {
            $totals[(string) $row->k] = ['key' => (string) $row->k, 'count' => (int) $row->c, 'visitors' => (int) $row->v];
        }

        foreach ($live as $row) {
            $totals[$row['key']] ??= ['key' => $row['key'], 'count' => 0, 'visitors' => 0];
            $totals[$row['key']]['count'] += $row['count'];
            $totals[$row['key']]['visitors'] += $row['visitors'];
        }

        $totals = array_values($totals);
        usort($totals, fn (array $a, array $b) => [$b['count'], $b['visitors'], $a['key']] <=> [$a['count'], $a['visitors'], $b['key']]);

        return $keys !== null ? $totals : array_slice($totals, 0, $limit);
    }

    /**
     * Percentage change against the previous period, or null when there is nothing to compare.
     */
    public static function change(int|float $current, int|float $previous): ?float
    {
        return $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : null;
    }

    /**
     * Visitors seen in the last few minutes (page views and the storefront's keep-alive ping).
     *
     * @return Collection<int, StatOnlineVisitor>
     */
    public function online(int $limit = 50): Collection
    {
        return $this->onlineQuery()->latest('last_seen_at')->limit($limit)->get();
    }

    public function onlineCount(): int
    {
        return $this->onlineQuery()->count();
    }

    /**
     * Whether any activity has been recorded at all (for the empty state).
     */
    public function hasData(): bool
    {
        return StatDaily::query()->exists() || StatEvent::query()->exists();
    }

    /**
     * A quoted column name ("key" and "count" are SQL keywords).
     */
    private static function wrap(string $column): string
    {
        return DB::connection((new StatDaily)->getConnectionName())->getQueryGrammar()->wrap($column);
    }

    /**
     * @return Builder<StatOnlineVisitor>
     */
    private function onlineQuery(): Builder
    {
        return StatOnlineVisitor::query()->where('last_seen_at', '>=', now()->subMinutes(Stats::ONLINE_MINUTES)->toDateTimeString());
    }

    /**
     * @return Builder<StatDaily>
     */
    private function daily(StatsPeriod $period, string $metric, string $dimension): Builder
    {
        return StatDaily::query()
            ->whereBetween('day', [$period->fromDay(), $period->toDay()])
            ->where('metric', $metric)
            ->where('dimension', $dimension);
    }

    /**
     * Totals of the days in the period that have events but are not rolled up yet.
     *
     * @return list<array{day: string, metric: string, dimension: string, key: string, count: int, visitors: int}>
     */
    private function liveRows(StatsPeriod $period): array
    {
        $id = $period->fromDay().'|'.$period->toDay();

        if (isset($this->live[$id])) {
            return $this->live[$id];
        }

        $rolled = StatDaily::query()
            ->whereBetween('day', [$period->fromDay(), $period->toDay()])
            ->where('metric', StatsAggregator::ROLLUP)
            ->toBase()
            ->pluck('day')
            ->map(fn ($day) => substr((string) $day, 0, 10))
            ->all();

        $days = StatEvent::query()
            ->whereBetween('day', [$period->fromDay(), $period->toDay()])
            ->when($rolled !== [], fn (Builder $q) => $q->whereNotIn('day', $rolled))
            ->distinct()
            ->toBase()
            ->pluck('day')
            ->map(fn ($day) => substr((string) $day, 0, 10))
            ->unique()
            ->all();

        $rows = [];
        $today = Stats::today()->toDateString();

        foreach ($days as $day) {
            $dayRows = Cache::remember("stats:live:{$day}", $day === $today ? 60 : 600, fn () => $this->aggregator->forDay($day));

            foreach ($dayRows as $row) {
                $rows[] = ['day' => $day] + $row;
            }
        }

        return $this->live[$id] = $rows;
    }
}
