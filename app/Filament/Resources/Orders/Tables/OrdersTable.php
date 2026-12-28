<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Enums\OrderStatus;
use App\Services\OrderService;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->label('订单号')->prefix('#')->searchable()->sortable(),
                TextColumn::make('created_at')->label('下单时间')->dateTime()->sortable(),
                TextColumn::make('email')->label('客户邮箱')->searchable(),
                TextColumn::make('shipping_address.country_code')->label('国家/地区'),
                TextColumn::make('status')->label('状态')->badge(),
                TextColumn::make('payment_method')
                    ->label('支付方式')
                    ->formatStateUsing(fn (?string $state) => OrderService::gatewayName($state))
                    ->toggleable(),
                TextColumn::make('total')
                    ->label('订单总额')
                    ->money(fn () => config('shop.currency'), divideBy: 100)
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label('订单状态')->options(OrderStatus::class)->multiple(),
            ])
            ->recordActions([
                ViewAction::make()->label('查看详情')->button(),
            ]);
    }
}
