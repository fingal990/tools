<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Models\Category;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name_zh')
                    ->label('分类名称')
                    ->description(fn (Category $record) => $record->name)
                    ->searchable(['name', 'name_zh'])
                    ->sortable(),
                TextColumn::make('parent.name')->label('上级分类')->placeholder('—'),
                TextColumn::make('products_count')->counts('products')->label('商品数量')->sortable(),
                TextColumn::make('sort_order')->label('排序')->sortable(),
                ToggleColumn::make('is_active')->label('前台显示')->onColor('success'),
            ])
            ->defaultSort('sort_order')
            ->filters([
                SelectFilter::make('parent')->label('上级分类')->relationship('parent', 'name'),
                TernaryFilter::make('is_active')->label('前台显示'),
            ])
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
