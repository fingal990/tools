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
                TextColumn::make('number')->prefix('#')->searchable()->sortable(),
                TextColumn::make('created_at')->label('Placed')->dateTime()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('shipping_address.country_code')->label('Country'),
                TextColumn::make('status')->badge(),
                TextColumn::make('payment_method')
                    ->label('Payment')
                    ->formatStateUsing(fn (?string $state) => OrderService::gatewayName($state))
                    ->toggleable(),
                TextColumn::make('total')
                    ->money(fn () => config('shop.currency'), divideBy: 100)
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->options(OrderStatus::class)->multiple(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
