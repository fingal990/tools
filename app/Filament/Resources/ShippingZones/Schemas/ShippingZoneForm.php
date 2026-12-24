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
                Section::make('Zone')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('sort_order')
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->helperText('If a country is in two zones, the zone with the lower number is used.'),
                        Toggle::make('is_rest_of_world')
                            ->label('Rest of world')
                            ->helperText('Ships to every country that is not listed in another zone.')
                            ->live()
                            ->columnSpanFull(),
                        Select::make('countries')
                            ->multiple()
                            ->searchable()
                            ->options(config('countries'))
                            ->required(fn (Get $get) => ! $get('is_rest_of_world'))
                            ->hidden(fn (Get $get) => (bool) $get('is_rest_of_world'))
                            ->columnSpanFull(),
                    ]),
                Section::make('Shipping methods')
                    ->description('Price = base price + price per kg for each started kilogram. Shipping is free when the order subtotal reaches "Free over".')
                    ->schema([
                        Repeater::make('methods')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('sort_order')
                            ->defaultItems(1)
                            ->addActionLabel('Add shipping method')
                            ->columns(3)
                            ->schema([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255)
                                    ->placeholder('Standard'),
                                TextInput::make('description')
                                    ->label('Delivery time')
                                    ->maxLength(255)
                                    ->placeholder('5-10 business days'),
                                Toggle::make('is_active')
                                    ->label('Active')
                                    ->default(true)
                                    ->inline(false),
                                MoneyInput::make('base_price')
                                    ->required()
                                    ->default(0),
                                MoneyInput::make('price_per_kg')
                                    ->label('Price per kg')
                                    ->required()
                                    ->default(0),
                                MoneyInput::make('free_over')
                                    ->label('Free over')
                                    ->helperText('Leave empty for no free shipping.'),
                            ]),
                    ]),
            ])
            ->columns(1);
    }
}
