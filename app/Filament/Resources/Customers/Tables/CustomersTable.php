<?php

namespace App\Filament\Resources\Customers\Tables;

use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CustomersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                IconColumn::make('email_verified_at')->label('Verified')->boolean(),
                TextColumn::make('orders_count')->counts('orders')->label('Orders')->sortable(),
                TextColumn::make('orders_sum_total')
                    ->label('Total spent')
                    ->sum(['orders' => fn (Builder $query) => $query->revenue()], 'total')
                    ->money(fn () => config('shop.currency'), divideBy: 100)
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('created_at')->label('Joined')->date()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('email_verified_at')->label('Email verified')->nullable(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
