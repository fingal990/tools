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
                TextColumn::make('name')->label('姓名')->searchable()->sortable(),
                TextColumn::make('email')->label('邮箱')->searchable(),
                IconColumn::make('email_verified_at')->label('已验证邮箱')->boolean(),
                TextColumn::make('orders_count')->counts('orders')->label('订单数')->sortable(),
                TextColumn::make('orders_sum_total')
                    ->label('累计消费')
                    ->sum(['orders' => fn (Builder $query) => $query->revenue()], 'total')
                    ->money(fn () => config('shop.currency'), divideBy: 100)
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('created_at')->label('注册时间')->date()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('email_verified_at')->label('邮箱验证状态')->nullable(),
            ])
            ->recordActions([
                ViewAction::make()->label('查看详情'),
            ]);
    }
}
