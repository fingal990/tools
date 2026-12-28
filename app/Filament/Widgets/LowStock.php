<?php

namespace App\Filament\Widgets;

use App\Enums\AdminPermission;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\StoreSettings;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class LowStock extends TableWidget
{
    protected static ?string $heading = '低库存预警';

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->hasPermission(AdminPermission::ManageCatalog);
    }

    public function table(Table $table): Table
    {
        $threshold = app(StoreSettings::class)->lowStockThreshold();

        return $table
            ->query(
                Product::query()
                    ->active()
                    ->with('variants')
                    ->where(fn (Builder $query) => $query
                        ->where(fn (Builder $simple) => $simple->whereDoesntHave('variants')->where('quantity', '<=', $threshold))
                        ->orWhereHas('variants', fn (Builder $variants) => $variants->where('quantity', '<=', $threshold)))
                    ->orderBy('name'),
            )
            ->description("当前在售且库存 ≤ {$threshold} 件的商品。可在「店铺设置」中调整预警阈值。")
            ->columns([
                TextColumn::make('name_zh')->label('商品名称（中文）')->placeholder(fn (Product $record) => $record->name),
                TextColumn::make('sku')->label('SKU')->placeholder('—'),
                TextColumn::make('stock')
                    ->label('当前库存')
                    ->state(fn (Product $record) => $record->hasVariants()
                        ? $record->variants
                            ->filter(fn (ProductVariant $variant) => $variant->quantity <= $threshold)
                            ->map(fn (ProductVariant $variant) => ($variant->name_zh ?: $variant->name).": {$variant->quantity}")
                            ->implode(', ')
                        : (string) $record->quantity),
            ])
            ->recordUrl(fn (Product $record) => ProductResource::getUrl('edit', ['record' => $record]))
            ->emptyStateHeading('所有商品库存充足')
            ->paginated([5]);
    }
}
