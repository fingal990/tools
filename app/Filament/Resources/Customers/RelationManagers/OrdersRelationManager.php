<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('number')
            ->columns([
                TextColumn::make('number')->prefix('#'),
                TextColumn::make('created_at')->label('Placed')->dateTime()->sortable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('total')->money(fn () => config('shop.currency'), divideBy: 100),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                ViewAction::make()->url(fn (Order $record) => OrderResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
