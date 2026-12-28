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

    protected ?string $heading = '近 30 天经营概览';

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
            $this->compared(Stat::make('营业额', Money::format($revenue)), $revenue, $previousRevenue)
                ->chart(array_values($report->dailyRevenue(self::DAYS))),
            $this->compared(Stat::make('已付款订单', number_format($orders)), $orders, $previousOrders),
            Stat::make('平均客单价', Money::format($orders > 0 ? intdiv($revenue, $orders) : 0))
                ->description('近 30 天成交均值')
                ->color('info'),
            Stat::make('新增客户数', number_format($report->newCustomers($from, $now)))
                ->description('近 30 天新注册')
                ->color('primary'),
        ];
    }

    /**
     * Adds "12% more than the previous 30 days" style text.
     */
    private function compared(Stat $stat, int $current, int $previous): Stat
    {
        if ($previous === 0) {
            return $stat->description($current > 0 ? '前 30 天暂无销售数据' : '暂无销售数据');
        }

        $change = (int) round(($current - $previous) / $previous * 100);

        return $stat
            ->description('较前 30 天'.($change >= 0 ? '增长 ' : '下降 ').abs($change).'%')
            ->descriptionIcon($change >= 0 ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown)
            ->color($change >= 0 ? 'success' : 'danger');
    }
}
