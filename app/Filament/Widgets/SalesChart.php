<?php

namespace App\Filament\Widgets;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Support\SalesReport;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

class SalesChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Revenue per day';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->hasPermission(AdminPermission::ViewReports);
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $daily = app(SalesReport::class)->dailyRevenue(30);

        return [
            'datasets' => [
                [
                    'label' => 'Revenue ('.config('shop.currency').')',
                    'data' => array_map(fn (int $cents) => round($cents / 100, 2), array_values($daily)),
                    'fill' => true,
                ],
            ],
            'labels' => array_map(fn (string $date) => CarbonImmutable::parse($date)->format('M j'), array_keys($daily)),
        ];
    }
}
