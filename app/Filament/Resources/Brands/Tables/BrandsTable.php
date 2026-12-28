<?php

namespace App\Filament\Resources\Brands\Tables;

use App\Models\Brand;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class BrandsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('logo')->label('Logo')->disk('public')->square(),
                TextColumn::make('name_zh')
                    ->label('品牌名称')
                    ->description(fn (Brand $record) => $record->name)
                    ->searchable(['name', 'name_zh'])
                    ->sortable(),
                TextColumn::make('products_count')->counts('products')->label('商品数量')->sortable(),
                ToggleColumn::make('is_active')->label('前台显示')->onColor('success'),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make()->label('编辑')->button(),
                DeleteAction::make()->label('删除')->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('批量删除'),
                ]),
            ]);
    }
}
