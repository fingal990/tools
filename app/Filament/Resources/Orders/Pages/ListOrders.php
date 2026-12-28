<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('全部订单')
                ->badge(Order::query()->count()),
            'pending' => Tab::make('待付款')
                ->badge(Order::query()->where('status', OrderStatus::Pending)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Pending)),
            'paid' => Tab::make('待发货')
                ->badge(Order::query()->where('status', OrderStatus::Paid)->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Paid)),
            'shipped' => Tab::make('已发货')
                ->badge(Order::query()->where('status', OrderStatus::Shipped)->count())
                ->badgeColor('primary')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Shipped)),
            'completed' => Tab::make('已完成')
                ->badge(Order::query()->where('status', OrderStatus::Completed)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Completed)),
        ];
    }
}
