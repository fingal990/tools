<?php

namespace App\Filament\Resources\TaxRates\Tables;

use App\Models\TaxRate;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TaxRatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('country_code')
                    ->label('Country')
                    ->formatStateUsing(fn (string $state) => config("countries.{$state}", $state))
                    ->sortable(),
                TextColumn::make('state')->placeholder('Whole country'),
                TextColumn::make('name'),
                TextColumn::make('rate')->state(fn (TaxRate $record) => $record->formattedRate()),
                IconColumn::make('applies_to_shipping')->label('Taxes shipping')->boolean(),
            ])
            ->defaultSort('country_code')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
