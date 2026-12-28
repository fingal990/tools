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
                    ->label('国家/地区')
                    ->formatStateUsing(fn (string $state) => config("countries.{$state}", $state))
                    ->sortable(),
                TextColumn::make('state')->label('州/省')->placeholder('全国统一'),
                TextColumn::make('name')->label('税种名称'),
                TextColumn::make('rate')->label('税率')->state(fn (TaxRate $record) => $record->formattedRate()),
                IconColumn::make('applies_to_shipping')->label('运费计税')->boolean(),
            ])
            ->defaultSort('country_code')
            ->recordActions([
                EditAction::make()->label('编辑'),
                DeleteAction::make()->label('删除'),
            ]);
    }
}
