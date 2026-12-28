<?php

namespace App\Filament\Widgets;

use App\Enums\AdminPermission;
use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Admin;
use App\Models\Order;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class OrdersToShip extends TableWidget
{
    protected static ?string $heading = '待发货订单';

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->hasPermission(AdminPermission::FulfillOrders);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Order::query()->where('status', OrderStatus::Paid)->oldest('paid_at'))
            ->columns([
                TextColumn::make('number')->label('订单号')->prefix('#'),
                TextColumn::make('paid_at')->label('付款时间')->since(),
                TextColumn::make('email')->label('客户邮箱'),
                TextColumn::make('shipping_address.country_code')->label('国家/地区'),
                TextColumn::make('shipping_method_name')->label('配送方式'),
                TextColumn::make('total')->label('订单总额')->money(fn () => config('shop.currency'), divideBy: 100),
            ])
            ->recordUrl(fn (Order $record) => OrderResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('暂无待发货订单')
            ->paginated([5]);
    }
}
