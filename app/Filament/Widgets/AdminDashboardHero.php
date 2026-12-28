<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use Filament\Widgets\Widget;

class AdminDashboardHero extends Widget
{
    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.admin-dashboard-hero';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'adminName' => auth('admin')->user()?->name ?? '管理员',
            'pendingOrders' => Order::query()->where('status', OrderStatus::Paid)->count(),
            'activeProducts' => Product::query()->where('is_active', true)->count(),
            'today' => now()->format('Y-m-d'),
        ];
    }
}
