<?php

namespace App\Filament\Resources\ShippingZones\Tables;

use App\Models\ShippingZone;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ShippingZonesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('区域名称')->searchable()->sortable(),
                TextColumn::make('countries')
                    ->label('覆盖国家/地区')
                    ->state(fn (ShippingZone $record) => $record->is_rest_of_world
                        ? '其他所有国家/地区'
                        : implode(', ', $record->countries ?? [])),
                TextColumn::make('methods_count')->counts('methods')->label('配送方式数'),
                TextColumn::make('sort_order')->label('排序')->sortable(),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()->label('编辑'),
                DeleteAction::make()->label('删除'),
            ]);
    }
}
