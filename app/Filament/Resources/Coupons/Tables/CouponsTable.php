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
                TextColumn::make('name')->label('活动名称')->searchable(),
                TextColumn::make('code')->label('优惠码')->placeholder('自动满减')->searchable()->badge(),
                TextColumn::make('discount')->label('优惠内容')->state(fn (Coupon $record) => $record->summary()),
                TextColumn::make('times_used')
                    ->label('已使用次数')
                    ->formatStateUsing(fn (Coupon $record) => $record->usage_limit ? "{$record->times_used} / {$record->usage_limit}" : (string) $record->times_used),
                TextColumn::make('ends_at')->label('结束时间')->dateTime()->placeholder('永久有效'),
                IconColumn::make('running')->label('进行中')->state(fn (Coupon $record) => $record->isRunning())->boolean(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                EditAction::make()->label('编辑'),
                DeleteAction::make()->label('删除'),
            ]);
    }
}
