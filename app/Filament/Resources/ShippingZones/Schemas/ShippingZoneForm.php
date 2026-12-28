<?php

namespace App\Filament\Resources\ShippingZones\Schemas;

use App\Filament\Forms\MoneyInput;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ShippingZoneForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('配送区域')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('区域名称')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('sort_order')
                            ->label('匹配优先级')
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->helperText('若同一国家出现在多个区域，优先匹配数字更小的区域。'),
                        Toggle::make('is_rest_of_world')
                            ->label('覆盖其他所有国家/地区')
                            ->helperText('开启后将作为兜底区域，匹配未被其他区域包含的国家/地区。')
                            ->live()
                            ->columnSpanFull(),
                        Select::make('countries')
                            ->label('包含国家/地区')
                            ->multiple()
                            ->searchable()
                            ->options(config('countries'))
                            ->required(fn (Get $get) => ! $get('is_rest_of_world'))
                            ->hidden(fn (Get $get) => (bool) $get('is_rest_of_world'))
                            ->columnSpanFull(),
                    ]),
                Section::make('配送方式')
                    ->description('运费计算公式：基础运费 + 首重/续重每公斤单价；订单小计达到「免邮门槛」时自动免运费。')
                    ->schema([
                        Repeater::make('methods')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('sort_order')
                            ->defaultItems(1)
                            ->addActionLabel('添加配送方式')
                            ->columns(3)
                            ->schema([
                                TextInput::make('name')
                                    ->label('方式名称')
                                    ->required()
                                    ->maxLength(255)
                                    ->placeholder('Standard'),
                                TextInput::make('description')
                                    ->label('预计时效')
                                    ->maxLength(255)
                                    ->placeholder('5-10 个工作日'),
                                Toggle::make('is_active')
                                    ->label('启用')
                                    ->default(true)
                                    ->inline(false),
                                MoneyInput::make('base_price')
                                    ->label('基础运费')
                                    ->required()
                                    ->default(0),
                                MoneyInput::make('price_per_kg')
                                    ->label('每公斤加收')
                                    ->required()
                                    ->default(0),
                                MoneyInput::make('free_over')
                                    ->label('满额免邮门槛')
                                    ->helperText('留空表示不免邮。'),
                            ]),
                    ]),
            ])
            ->columns(1);
    }
}
