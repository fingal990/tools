<?php

namespace App\Console\Commands;

use App\Models\StatDaily;
use App\Models\StatEvent;
use App\Models\StatOnlineVisitor;
use App\Support\Stats\Stats;
use App\Support\Stats\StatsAggregator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('stats:prune')]
#[Description('Delete visit details older than 90 days (their daily totals stay) and forget visitors who left')]
class PruneStats extends Command
{
    public function handle(): int
    {
        $cutoff = Stats::today()->subDays(Stats::KEEP_DAYS)->toDateString();

        // Only days whose totals are safely in stat_daily.
        $days = StatDaily::query()
            ->where('metric', StatsAggregator::ROLLUP)
            ->where('day', '<', $cutoff)
            ->toBase()
            ->pluck('day')
            ->map(fn ($day) => substr((string) $day, 0, 10))
            ->all();

        $events = 0;

        foreach (array_chunk($days, 50) as $chunk) {
            do {
                $deleted = StatEvent::query()->whereIn('day', $chunk)->limit(5000)->delete();
                $events += $deleted;
            } while ($deleted > 0);
        }

        $online = StatOnlineVisitor::query()->where('last_seen_at', '<', now()->subHour()->toDateTimeString())->delete();

        $this->info("Deleted {$events} old events and {$online} offline visitors.");

        return self::SUCCESS;
    }
}
