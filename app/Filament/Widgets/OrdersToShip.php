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
    protected static ?string $heading = 'Paid orders waiting to ship';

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
                TextColumn::make('number')->prefix('#'),
                TextColumn::make('paid_at')->label('Paid')->since(),
                TextColumn::make('email'),
                TextColumn::make('shipping_address.country_code')->label('Country'),
                TextColumn::make('shipping_method_name')->label('Shipping'),
                TextColumn::make('total')->money(fn () => config('shop.currency'), divideBy: 100),
            ])
            ->recordUrl(fn (Order $record) => OrderResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Nothing to ship right now')
            ->paginated([5]);
    }
}
