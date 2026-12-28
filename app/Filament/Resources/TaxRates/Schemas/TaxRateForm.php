<?php

namespace App\Filament\Resources\TaxRates\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class TaxRateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('税种名称')
                    ->required()
                    ->maxLength(255)
                    ->placeholder('VAT')
                    ->helperText('结算页将向客户展示此税种名称。'),
                Select::make('country_code')
                    ->label('国家/地区')
                    ->options(config('countries'))
                    ->searchable()
                    ->required()
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('state', filled($get('state')) ? $get('state') : null))
                    ->validationMessages(['unique' => '该国家/地区与州省组合已存在税率配置。']),
                TextInput::make('state')
                    ->label('州 / 省')
                    ->maxLength(100)
                    ->helperText('留空表示全国统一税率；填写时需与客户输入一致（例如 "CA"）。'),
                TextInput::make('rate')
                    ->label('税率')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(100)
                    ->step(0.001)
                    ->suffix('%')
                    ->required(),
                Toggle::make('applies_to_shipping')
                    ->label('运费同步计税')
                    ->default(true),
            ]);
    }
}
