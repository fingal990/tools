<?php

namespace App\Support\Stats;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Throwable;

/**
 * The date range of 工作台 → 访问统计, in statistics days (Beijing time by default).
 * Up to 31 days are shown by day, up to six months by week (Monday to Sunday), longer
 * ranges by month.
 */
final class StatsPeriod
{
    public const PRESETS = [
        'today' => '今天',
        'yesterday' => '昨天',
        '7d' => '最近 7 天',
        '30d' => '最近 30 天',
        'this_month' => '本月',
        'last_month' => '上月',
        'custom' => '自定义',
    ];

    public const DEFAULT_PRESET = '7d';

    public const MAX_DAYS = 731;

    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $preset,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $preset = (string) $request->query('period', self::DEFAULT_PRESET);

        if ($preset === 'custom') {
            $from = self::parseDay($request->query('from'));
            $to = self::parseDay($request->query('to'));

            if ($from !== null && $to !== null) {
                return self::custom($from, $to);
            }

            $preset = self::DEFAULT_PRESET;
        }

        return self::preset(array_key_exists($preset, self::PRESETS) ? $preset : self::DEFAULT_PRESET);
    }

    public static function preset(string $preset): self
    {
        $today = Stats::today();

        [$from, $to] = match ($preset) {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            '30d' => [$today->subDays(29), $today],
            'this_month' => [$today->startOfMonth(), $today],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            default => [$today->subDays(6), $today],
        };

        return new self($from, $to, array_key_exists($preset, self::PRESETS) && $preset !== 'custom' ? $preset : self::DEFAULT_PRESET);
    }

    /**
     * Swapped if given backwards, not later than today, at most MAX_DAYS long (keeps the end).
     */
    public static function custom(CarbonImmutable $from, CarbonImmutable $to): self
    {
        $today = Stats::today();
        // Calendar days in the statistics time zone, whatever zone the dates came in.
        $from = CarbonImmutable::parse($from->toDateString(), Stats::timezone());
        $to = CarbonImmutable::parse($to->toDateString(), Stats::timezone());

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $to = $to->min($today);
        $from = $from->min($to)->max($to->subDays(self::MAX_DAYS - 1));

        return new self($from->startOfDay(), $to->startOfDay(), 'custom');
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    public function fromDay(): string
    {
        return $this->from->toDateString();
    }

    public function toDay(): string
    {
        return $this->to->toDateString();
    }

    public function includesToday(): bool
    {
        return $this->to->toDateString() === Stats::today()->toDateString();
    }

    /**
     * day, week or month
     */
    public function grouping(): string
    {
        return match (true) {
            $this->days() <= 31 => 'day',
            $this->days() <= 183 => 'week',
            default => 'month',
        };
    }

    /**
     * The period to compare with: the previous calendar month for the month presets,
     * otherwise the same number of days right before.
     */
    public function previous(): self
    {
        if ($this->preset === 'this_month' || $this->preset === 'last_month') {
            $start = $this->from->subMonthNoOverflow()->startOfMonth();
            $end = $this->preset === 'last_month'
                ? $start->endOfMonth()->startOfDay()
                : $start->addDays($this->days() - 1)->min($start->endOfMonth()->startOfDay());

            return new self($start, $end, 'custom');
        }

        $length = $this->days();

        return new self($this->from->subDays($length), $this->from->subDay(), 'custom');
    }

    /**
     * The groups of the chart, in order.
     *
     * @return list<array{key: string, label: string, from: string, to: string}>
     */
    public function buckets(): array
    {
        $buckets = [];
        $grouping = $this->grouping();
        $cursor = match ($grouping) {
            'week' => $this->from->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $this->from->startOfMonth(),
            default => $this->from,
        };

        while ($cursor->lte($this->to)) {
            $end = match ($grouping) {
                'week' => $cursor->addDays(6),
                'month' => $cursor->endOfMonth()->startOfDay(),
                default => $cursor,
            };
            $from = $cursor->max($this->from);
            $to = $end->min($this->to);

            $buckets[] = [
                'key' => $cursor->toDateString(),
                'label' => match ($grouping) {
                    'week' => $from->format('n月j日').'–'.($from->month === $to->month ? $to->format('j日') : $to->format('n月j日')),
                    'month' => $cursor->format('Y年n月'),
                    default => $cursor->format('n月j日'),
                },
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ];

            $cursor = $end->addDay();
        }

        return $buckets;
    }

    /**
     * The bucket key a day belongs to.
     */
    public function bucketOf(string $day): string
    {
        $date = CarbonImmutable::parse($day, Stats::timezone());

        return match ($this->grouping()) {
            'week' => $date->startOfWeek(CarbonImmutable::MONDAY)->toDateString(),
            'month' => $date->startOfMonth()->toDateString(),
            default => $date->toDateString(),
        };
    }

    /**
     * e.g. "2027年1月4日 – 1月10日" or "2027年1月5日".
     */
    public function label(): string
    {
        if ($this->days() === 1) {
            return $this->from->format('Y年n月j日');
        }

        $end = $this->from->year === $this->to->year ? $this->to->format('n月j日') : $this->to->format('Y年n月j日');

        return $this->from->format('Y年n月j日').' – '.$end;
    }

    /**
     * Query string for links that keep this period.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        return $this->preset === 'custom'
            ? ['period' => 'custom', 'from' => $this->fromDay(), 'to' => $this->toDay()]
            : ['period' => $this->preset];
    }

    private static function parseDay(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, Stats::timezone());
        } catch (Throwable) {
            return null;
        }

        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }
}
