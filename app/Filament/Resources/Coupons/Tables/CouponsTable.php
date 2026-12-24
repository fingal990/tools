<?php

namespace App\Filament\Resources\Coupons\Tables;

use App\Models\Coupon;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CouponsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('code')->placeholder('Automatic')->searchable()->badge(),
                TextColumn::make('discount')->state(fn (Coupon $record) => $record->summary()),
                TextColumn::make('times_used')
                    ->label('Used')
                    ->formatStateUsing(fn (Coupon $record) => $record->usage_limit ? "{$record->times_used} / {$record->usage_limit}" : (string) $record->times_used),
                TextColumn::make('ends_at')->label('Ends')->dateTime()->placeholder('Never'),
                IconColumn::make('running')->label('Running now')->state(fn (Coupon $record) => $record->isRunning())->boolean(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
