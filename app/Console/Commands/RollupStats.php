<?php

namespace App\Console\Commands;

use App\Models\StatDaily;
use App\Models\StatEvent;
use App\Support\Stats\Stats;
use App\Support\Stats\StatsAggregator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('stats:rollup {--days=3 : Also recount this many finished days, even if they were rolled up before}')]
#[Description('Add up finished days of the visit statistics into daily totals (kept forever)')]
class RollupStats extends Command
{
    public function handle(StatsAggregator $aggregator): int
    {
        $today = Stats::today();
        $recount = $today->subDays(max(1, (int) $this->option('days')))->toDateString();

        $rolled = StatDaily::query()->where('metric', StatsAggregator::ROLLUP)->toBase()->pluck('day')
            ->map(fn ($day) => substr((string) $day, 0, 10))->all();

        // Finished days with details: the last few always, older ones if they were missed
        // (e.g. the cron job was not running).
        $days = StatEvent::query()->where('day', '<', $today->toDateString())->distinct()->orderBy('day')->toBase()->pluck('day')
            ->map(fn ($day) => substr((string) $day, 0, 10))
            ->filter(fn (string $day) => $day >= $recount || ! in_array($day, $rolled, true))
            ->unique()
            ->values();

        foreach ($days as $day) {
            $events = $aggregator->rollup($day);
            $this->line("{$day}: {$events} events");
        }

        $this->info("Rolled up {$days->count()} day(s).");

        return self::SUCCESS;
    }
}
