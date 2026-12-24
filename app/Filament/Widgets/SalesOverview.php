<?php

namespace App\Filament\Widgets;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Support\Money;
use App\Support\SalesReport;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SalesOverview extends StatsOverviewWidget
{
    private const DAYS = 30;

    protected static ?int $sort = 1;

    protected ?string $heading = 'Last 30 days';

    public static function canView(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->hasPermission(AdminPermission::ViewReports);
    }

    protected function getStats(): array
    {
        $report = app(SalesReport::class);

        $now = now();
        $from = $now->copy()->subDays(self::DAYS);
        $previousFrom = $from->copy()->subDays(self::DAYS);

        $revenue = $report->revenue($from, $now);
        $previousRevenue = $report->revenue($previousFrom, $from);
        $orders = $report->orderCount($from, $now);
        $previousOrders = $report->orderCount($previousFrom, $from);

        return [
            $this->compared(Stat::make('Revenue', Money::format($revenue)), $revenue, $previousRevenue)
                ->chart(array_values($report->dailyRevenue(self::DAYS))),
            $this->compared(Stat::make('Paid orders', number_format($orders)), $orders, $previousOrders),
            Stat::make('Average order', Money::format($orders > 0 ? intdiv($revenue, $orders) : 0)),
            Stat::make('New customers', number_format($report->newCustomers($from, $now))),
        ];
    }

    /**
     * Adds "12% more than the previous 30 days" style text.
     */
    private function compared(Stat $stat, int $current, int $previous): Stat
    {
        if ($previous === 0) {
            return $stat->description($current > 0 ? 'No sales in the previous 30 days' : 'No sales yet');
        }

        $change = (int) round(($current - $previous) / $previous * 100);

        return $stat
            ->description(abs($change).'% '.($change >= 0 ? 'more' : 'less').' than the previous 30 days')
            ->descriptionIcon($change >= 0 ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown)
            ->color($change >= 0 ? 'success' : 'danger');
    }
}
