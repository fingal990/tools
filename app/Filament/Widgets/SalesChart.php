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

    protected ?string $heading = '每日营收趋势（近 30 天）';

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

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'suggestedMax' => 100,
                ],
            ],
        ];
    }

    protected function getData(): array
    {
        $daily = app(SalesReport::class)->dailyRevenue(30);

        return [
            'datasets' => [
                [
                    'label' => '营收 ('.config('shop.currency').')',
                    'data' => array_map(fn (int $cents) => round($cents / 100, 2), array_values($daily)),
                    'fill' => true,
                    'borderColor' => '#0284c7',
                    'backgroundColor' => 'rgba(14, 165, 233, 0.12)',
                ],
            ],
            'labels' => array_map(fn (string $date) => CarbonImmutable::parse($date)->format('m-d'), array_keys($daily)),
        ];
    }
}
