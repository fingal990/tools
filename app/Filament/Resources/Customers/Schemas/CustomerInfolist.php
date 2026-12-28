<?php

namespace App\Filament\Resources\Customers\Schemas;

use App\Models\Address;
use App\Models\User;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CustomerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('客户资料')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')->label('姓名'),
                        TextEntry::make('email')->label('电子邮箱'),
                        TextEntry::make('email_verified_at')->label('邮箱验证时间')->dateTime()->placeholder('未验证'),
                        TextEntry::make('created_at')->label('注册时间')->dateTime(),
                        TextEntry::make('paid_orders')
                            ->label('已付款订单数')
                            ->state(fn (User $record) => $record->orders()->revenue()->count()),
                        TextEntry::make('total_spent')
                            ->label('累计消费金额')
                            ->state(fn (User $record) => Money::format((int) $record->orders()->revenue()->sum('total'))),
                    ]),
                Section::make('收货地址簿')
                    ->schema([
                        RepeatableEntry::make('addresses')
                            ->hiddenLabel()
                            ->placeholder('暂无保存的收货地址。')
                            ->schema([
                                TextEntry::make('lines')
                                    ->hiddenLabel()
                                    ->state(fn (Address $record) => implode(', ', $record->lines()))
                                    ->helperText(fn (Address $record) => $record->is_default ? '默认地址' : null),
                            ]),
                    ]),
            ])
            ->columns(1);
    }
}
