<?php

namespace Tests\Feature\Stats;

use App\Models\StatDaily;
use App\Models\StatEvent;
use App\Models\StatOnlineVisitor;
use App\Support\Stats\StatsAggregator;
use App\Support\Stats\StatsPeriod;
use App\Support\Stats\StatsReport;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StatsReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 10:00 on 10 March 2027 in Beijing
        $this->travelTo(Carbon::parse('2027-03-10 02:00:00', 'UTC'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function event(string $day, string $type, string $visitor, array $attributes = []): void
    {
        StatEvent::query()->insert([
            'occurred_at' => $day.' 03:00:00',
            'day' => $day,
            'visitor' => str_pad($visitor, 32, '0'),
            'is_entry' => false,
            'type' => $type,
            'path' => '/',
            'source' => 'direct',
            'device' => 'desktop',
            'browser' => 'Chrome',
            ...$attributes,
        ]);
    }

    private function seedDay(string $day): void
    {
        $this->event($day, 'page_view', 'a', ['is_entry' => true, 'source' => 'search', 'source_name' => 'Google', 'referrer_host' => 'google.com', 'country' => 'FI']);
        $this->event($day, 'product_view', 'a', ['subject_type' => 'product', 'subject_id' => 7, 'product_id' => 7, 'path' => '/product/p4', 'source' => 'search', 'source_name' => 'Google', 'country' => 'FI']);
        $this->event($day, 'product_view', 'b', ['is_entry' => true, 'subject_type' => 'product', 'subject_id' => 7, 'product_id' => 7, 'path' => '/product/p4', 'source' => 'campaign', 'source_name' => 'newsletter', 'campaign' => 'spring', 'device' => 'mobile', 'country' => 'DE']);
        $this->event($day, 'product_view', 'b', ['subject_type' => 'product', 'subject_id' => 8, 'product_id' => 8, 'path' => '/product/p3', 'source' => 'campaign', 'source_name' => 'newsletter', 'device' => 'mobile', 'country' => 'DE']);
        $this->event($day, 'search', 'b', ['path' => '/search', 'term' => 'p4.81', 'results' => 3, 'device' => 'mobile', 'country' => 'DE']);
        $this->event($day, 'search', 'c', ['is_entry' => true, 'path' => '/search', 'term' => 'oled', 'results' => 0]);
        $this->event($day, 'quote_open', 'a', ['path' => '/quote', 'product_id' => 7, 'country' => 'FI']);
        $this->event($day, 'quote_calculate', 'a', ['path' => '/quote/calculate', 'product_id' => 7, 'country' => 'FI']);
        $this->event($day, 'quote_pdf', 'a', ['path' => '/quotes/{quote}/pdf', 'subject_type' => 'quote', 'subject_id' => 1, 'product_id' => 7, 'country' => 'FI']);
    }

    /**
     * @param  list<array{metric: string, dimension: string, key: string, count: int, visitors: int}>  $rows
     */
    private function row(array $rows, string $metric, string $dimension = '', string $key = ''): ?array
    {
        foreach ($rows as $row) {
            if ($row['metric'] === $metric && $row['dimension'] === $dimension && $row['key'] === $key) {
                return [$row['count'], $row['visitors']];
            }
        }

        return null;
    }

    public function test_a_day_is_added_up_into_daily_totals(): void
    {
        $this->seedDay('2027-03-09');
        $this->event('2027-03-08', 'page_view', 'z');

        $rows = app(StatsAggregator::class)->forDay('2027-03-09');

        // 7 page views (the quote calculator page counts) by 3 visitors; actions are not page views
        $this->assertSame([7, 3], $this->row($rows, 'traffic'));
        $this->assertSame([3, 3], $this->row($rows, 'visits'));
        $this->assertSame([1, 1], $this->row($rows, 'visits', 'source', 'search'));
        $this->assertSame([1, 1], $this->row($rows, 'visits', 'source', 'campaign'));
        $this->assertSame([1, 1], $this->row($rows, 'visits', 'source', 'direct'));
        $this->assertSame([1, 1], $this->row($rows, 'visits', 'source_name', 'search|Google'));
        $this->assertSame([1, 1], $this->row($rows, 'visits', 'campaign', 'spring'));
        $this->assertSame([1, 1], $this->row($rows, 'visits', 'entry', '/product/p4'));
        $this->assertSame([3, 2], $this->row($rows, 'product_view'));
        $this->assertSame([2, 2], $this->row($rows, 'product_view', 'subject', '7'));
        $this->assertSame([1, 1], $this->row($rows, 'product_view', 'subject', '8'));
        $this->assertSame([2, 2], $this->row($rows, 'traffic', 'path', '/product/p4'));
        $this->assertSame([3, 1], $this->row($rows, 'traffic', 'device', 'mobile'));
        $this->assertSame([3, 1], $this->row($rows, 'traffic', 'country', 'FI'));
        $this->assertSame([1, 1], $this->row($rows, 'traffic', 'country', ''));
        $this->assertSame([1, 1], $this->row($rows, 'quote_calculate', 'product', '7'));
        $this->assertSame([1, 1], $this->row($rows, 'quote_pdf', 'country', 'FI'));
        $this->assertSame([1, 1], $this->row($rows, 'quote_open', 'product', '7'));
        $this->assertSame([1, 1], $this->row($rows, 'search', 'term', 'p4.81'));
        $this->assertSame([1, 1], $this->row($rows, 'search', 'zero', 'oled'));
        $this->assertNull($this->row($rows, 'search', 'zero', 'p4.81'));
        // Quotations are not "subjects" of page views
        $this->assertNull($this->row($rows, 'quote_pdf', 'subject', '1'));

        $this->assertSame([], app(StatsAggregator::class)->forDay('2027-03-07'));
    }

    public function test_rolling_up_gives_the_same_numbers_and_can_be_repeated(): void
    {
        $this->seedDay('2027-03-08');
        $this->seedDay('2027-03-09');
        $this->seedDay('2027-03-10');

        $report = fn () => app(StatsReport::class);
        $period = StatsPeriod::preset('7d');
        $before = [$report()->total($period, 'traffic'), $report()->total($period, 'product_view', 'subject', '7'), $report()->top($period, 'traffic', 'path', 3)];

        $this->artisan('stats:rollup')->expectsOutputToContain('Rolled up 2 day(s).')->assertSuccessful();
        $this->artisan('stats:rollup')->assertSuccessful();

        $this->assertSame(['2027-03-08', '2027-03-09'], StatDaily::query()->where('metric', 'rollup')->orderBy('day')->pluck('day')->map->toDateString()->all());
        $this->assertSame(9, StatDaily::query()->where('metric', 'rollup')->value('count'));
        $this->assertSame(StatDaily::query()->where('day', '2027-03-09')->count(), StatDaily::query()->where('day', '2027-03-08')->count());

        $after = [$report()->total($period, 'traffic'), $report()->total($period, 'product_view', 'subject', '7'), $report()->top($period, 'traffic', 'path', 3)];
        $this->assertSame($before, $after);
        $this->assertSame(['count' => 21, 'visitors' => 9], $after[0]);
        $this->assertSame(['count' => 6, 'visitors' => 6], $after[1]);
        $this->assertSame(['key' => '/product/p4', 'count' => 6, 'visitors' => 6], $after[2][0]);
    }

    public function test_missed_days_are_rolled_up_later_and_old_details_are_pruned(): void
    {
        $this->seedDay('2026-12-09');
        $this->seedDay('2026-12-10');
        $this->seedDay('2027-03-09');
        StatOnlineVisitor::query()->insert([
            ['visitor' => str_repeat('a', 32), 'last_seen_at' => now()->subMinutes(2)->toDateTimeString(), 'path' => '/'],
            ['visitor' => str_repeat('b', 32), 'last_seen_at' => now()->subHours(2)->toDateTimeString(), 'path' => '/'],
        ]);

        // Not rolled up yet: nothing is deleted.
        $this->artisan('stats:prune')->assertSuccessful();
        $this->assertSame(27, StatEvent::query()->count());
        $this->assertSame([str_repeat('a', 32)], StatOnlineVisitor::query()->pluck('visitor')->all());

        $this->artisan('stats:rollup')->expectsOutputToContain('Rolled up 3 day(s).')->assertSuccessful();
        $this->artisan('stats:prune')->assertSuccessful();

        // Details are kept for 90 days: 10 December is kept, 9 December is deleted.
        $this->assertSame(['2026-12-10', '2027-03-09'], StatEvent::query()->toBase()->distinct()->orderBy('day')->pluck('day')->map(fn ($day) => substr($day, 0, 10))->all());

        // The totals of the pruned day stay, and rolling up again does not wipe them.
        $this->artisan('stats:rollup --days=200')->assertSuccessful();
        $old = StatsPeriod::custom(CarbonImmutable::parse('2026-12-09'), CarbonImmutable::parse('2026-12-09'));
        $this->assertSame(['count' => 7, 'visitors' => 3], app(StatsReport::class)->total($old, 'traffic'));
    }

    public function test_live_numbers_can_overtake_the_stored_top_list(): void
    {
        $this->event('2027-03-09', 'page_view', 'a', ['path' => '/old']);
        $this->event('2027-03-09', 'page_view', 'b', ['path' => '/old']);
        $this->event('2027-03-09', 'page_view', 'c', ['path' => '/today']);
        $this->artisan('stats:rollup')->assertSuccessful();

        foreach (['d', 'e', 'f'] as $visitor) {
            $this->event('2027-03-10', 'page_view', $visitor, ['path' => '/today']);
        }

        $top = app(StatsReport::class)->top(StatsPeriod::preset('7d'), 'traffic', 'path', 1);

        $this->assertSame([['key' => '/today', 'count' => 4, 'visitors' => 4]], $top);
        $this->assertSame(
            [['key' => '/old', 'count' => 2, 'visitors' => 2]],
            app(StatsReport::class)->top(StatsPeriod::preset('7d'), 'traffic', 'path', keys: ['/old', '/missing']),
        );
    }

    public function test_series_are_grouped_by_day_week_or_month(): void
    {
        $this->event('2027-03-01', 'page_view', 'a');
        $this->event('2027-03-07', 'page_view', 'a');
        $this->event('2027-03-08', 'page_view', 'a');
        $this->event('2027-03-08', 'page_view', 'b');
        $this->artisan('stats:rollup --days=30')->assertSuccessful();
        $this->event('2027-03-10', 'page_view', 'c');

        $daily = app(StatsReport::class)->series(StatsPeriod::preset('this_month'), ['traffic']);
        $this->assertCount(10, $daily['traffic']);
        $this->assertSame(['count' => 2, 'visitors' => 2], $daily['traffic']['2027-03-08']);
        $this->assertSame(['count' => 1, 'visitors' => 1], $daily['traffic']['2027-03-10']);
        $this->assertSame(['count' => 0, 'visitors' => 0], $daily['traffic']['2027-03-09']);

        $weekly = StatsPeriod::custom(CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-03-10'));
        $this->assertSame('week', $weekly->grouping());
        $series = app(StatsReport::class)->series($weekly, ['traffic']);
        // Weeks start on Monday: 1 March 2027 is a Monday
        $this->assertSame(['count' => 2, 'visitors' => 2], $series['traffic']['2027-03-01']);
        $this->assertSame(['count' => 3, 'visitors' => 3], $series['traffic']['2027-03-08']);
        $this->assertSame('2026-12-28', array_key_first($series['traffic']));
        $this->assertSame('1月1日–3日', $weekly->buckets()[0]['label']);
        $this->assertSame('3月8日–10日', last($weekly->buckets())['label']);

        $monthly = StatsPeriod::custom(CarbonImmutable::parse('2026-01-15'), CarbonImmutable::parse('2027-03-10'));
        $this->assertSame('month', $monthly->grouping());
        $this->assertSame(['count' => 5, 'visitors' => 5], app(StatsReport::class)->series($monthly, ['traffic'])['traffic']['2027-03-01']);
        $this->assertSame('2026年1月', $monthly->buckets()[0]['label']);
        $this->assertCount(15, $monthly->buckets());
    }

    public function test_periods_and_their_comparison(): void
    {
        $range = fn (StatsPeriod $p) => [$p->fromDay(), $p->toDay()];

        $this->assertSame(['2027-03-10', '2027-03-10'], $range(StatsPeriod::preset('today')));
        $this->assertSame(['2027-03-09', '2027-03-09'], $range(StatsPeriod::preset('today')->previous()));
        $this->assertSame(['2027-03-09', '2027-03-09'], $range(StatsPeriod::preset('yesterday')));
        $this->assertSame(['2027-03-04', '2027-03-10'], $range(StatsPeriod::preset('7d')));
        $this->assertSame(['2027-02-25', '2027-03-03'], $range(StatsPeriod::preset('7d')->previous()));
        $this->assertSame(['2027-02-09', '2027-03-10'], $range(StatsPeriod::preset('30d')));
        $this->assertSame(['2027-03-01', '2027-03-10'], $range(StatsPeriod::preset('this_month')));
        $this->assertSame(['2027-02-01', '2027-02-10'], $range(StatsPeriod::preset('this_month')->previous()));
        $this->assertSame(['2027-02-01', '2027-02-28'], $range(StatsPeriod::preset('last_month')));
        $this->assertSame(['2027-01-01', '2027-01-31'], $range(StatsPeriod::preset('last_month')->previous()));

        $request = fn (array $query) => StatsPeriod::fromRequest(Request::create('/admin/statistics', 'GET', $query));
        $this->assertSame(['2027-01-05', '2027-02-10'], $range($request(['period' => 'custom', 'from' => '2027-02-10', 'to' => '2027-01-05'])));
        $this->assertSame(['2027-03-01', '2027-03-10'], $range($request(['period' => 'custom', 'from' => '2027-03-01', 'to' => '2027-12-31'])));
        $this->assertSame(['2025-03-10', '2027-03-10'], $range($request(['period' => 'custom', 'from' => '2015-01-01', 'to' => '2027-03-10'])));
        $this->assertSame(731, $request(['period' => 'custom', 'from' => '2015-01-01', 'to' => '2027-03-10'])->days());
        $this->assertSame('7d', $request(['period' => 'custom', 'from' => '2027-02-30', 'to' => '2027-03-01'])->preset);
        $this->assertSame('7d', $request(['period' => 'forever'])->preset);
        $this->assertSame(['period' => 'custom', 'from' => '2027-01-05', 'to' => '2027-02-10'], $request(['period' => 'custom', 'from' => '2027-01-05', 'to' => '2027-02-10'])->query());

        $this->assertSame('2027年3月4日 – 3月10日', StatsPeriod::preset('7d')->label());
        $this->assertSame(50.0, StatsReport::change(150, 100));
        $this->assertSame(-25.0, StatsReport::change(75, 100));
        $this->assertNull(StatsReport::change(5, 0));
    }

    public function test_online_visitors_are_those_seen_in_the_last_five_minutes(): void
    {
        StatOnlineVisitor::query()->insert([
            ['visitor' => str_repeat('a', 32), 'last_seen_at' => now()->subMinutes(4)->toDateTimeString(), 'path' => '/a'],
            ['visitor' => str_repeat('b', 32), 'last_seen_at' => now()->subMinutes(6)->toDateTimeString(), 'path' => '/b'],
            ['visitor' => str_repeat('c', 32), 'last_seen_at' => now()->toDateTimeString(), 'path' => '/c'],
        ]);

        $this->assertSame(2, app(StatsReport::class)->onlineCount());
        $this->assertSame(['/c', '/a'], app(StatsReport::class)->online()->pluck('path')->all());
    }

    public function test_the_jobs_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events())->keyBy(fn ($event) => trim(preg_replace('/^.*artisan[\'"]?\s+/', '', (string) $event->command)));

        $this->assertSame('20 0 * * *', $events['stats:rollup']->expression);
        $this->assertSame('Asia/Shanghai', $events['stats:rollup']->timezone);
        $this->assertSame('0 * * * *', $events['stats:prune']->expression);
    }
}
