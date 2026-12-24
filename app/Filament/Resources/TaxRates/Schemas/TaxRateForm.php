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
                    ->required()
                    ->maxLength(255)
                    ->placeholder('VAT')
                    ->helperText('Shown to customers at checkout.'),
                Select::make('country_code')
                    ->label('Country')
                    ->options(config('countries'))
                    ->searchable()
                    ->required()
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('state', filled($get('state')) ? $get('state') : null))
                    ->validationMessages(['unique' => 'There is already a rate for this country and state.']),
                TextInput::make('state')
                    ->label('State / province')
                    ->maxLength(100)
                    ->helperText('Leave empty for the whole country. Must match what customers type, e.g. "CA".'),
                TextInput::make('rate')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(100)
                    ->step(0.001)
                    ->suffix('%')
                    ->required(),
                Toggle::make('applies_to_shipping')
                    ->label('Also tax shipping')
                    ->default(true),
            ]);
    }
}
