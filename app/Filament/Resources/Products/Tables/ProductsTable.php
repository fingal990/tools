<?php

namespace App\Filament\Resources\Products\Tables;

use App\Models\Product;
use App\Support\StoreSettings;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        $threshold = app(StoreSettings::class)->lowStockThreshold();

        return $table
            ->columns([
                ImageColumn::make('images')
                    ->label('主图')
                    ->disk('public')
                    ->limit(1)
                    ->defaultImageUrl('data:image/svg+xml;utf8,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 48 48" fill="none"><rect width="48" height="48" rx="8" fill="#F1F5F9"/><path d="M16 32L21 26L25 30L30 24L34 32H16Z" fill="#CBD5E1"/><circle cx="20" cy="19" r="2.5" fill="#CBD5E1"/></svg>'))
                    ->square(),
                TextColumn::make('name_zh')
                    ->label('商品名称（中/英）')
                    ->description(fn (Product $record) => $record->name)
                    ->wrap()
                    ->searchable(['name', 'name_zh', 'sku'])
                    ->sortable(),
                TextColumn::make('brand.name')->label('品牌')->placeholder('—')->limit(16)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('price')
                    ->label('售价')
                    ->money(fn () => config('shop.currency'), divideBy: 100)
                    ->sortable(),
                TextColumn::make('quantity')
                    ->label('库存')
                    ->badge()
                    ->color(fn (int $state): string => match (true) {
                        $state <= 0 => 'danger',
                        $state <= $threshold => 'warning',
                        default => 'success',
                    })
                    ->sortable(),
                ToggleColumn::make('is_active')->label('前台显示')->onColor('success'),
                ToggleColumn::make('is_featured')->label('首页精选')->onColor('info'),
                TextColumn::make('updated_at')->label('更新时间')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                SelectFilter::make('brand')->label('品牌筛选')->relationship('brand', 'name')->native(false),
                SelectFilter::make('categories')->label('分类筛选')->relationship('categories', 'name')->multiple(),
            ], layout: FiltersLayout::AboveContent)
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
