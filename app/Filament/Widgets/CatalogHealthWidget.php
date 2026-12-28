<?php

namespace App\Filament\Widgets;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use App\Support\StoreSettings;
use Filament\Widgets\Widget;

class CatalogHealthWidget extends Widget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.catalog-health-widget';

    public static function canView(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->hasPermission(AdminPermission::ManageCatalog);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $total = Product::query()->count();
        $active = Product::query()->where('is_active', true)->count();
        $bilingual = Product::query()->whereNotNull('name_zh')->where('name_zh', '!=', '')->count();
        $withImages = Product::query()->whereNotNull('images')->where('images', '!=', '[]')->count();
        $threshold = app(StoreSettings::class)->lowStockThreshold();
        $healthyStock = Product::query()->where('quantity', '>', $threshold)->count();

        $pct = fn (int $count): int => $total > 0 ? (int) round($count / $total * 100) : 0;

        $categories = Category::query()
            ->withCount('products')
            ->orderByDesc('products_count')
            ->limit(8)
            ->get();

        $maxCatCount = max(1, (int) ($categories->max('products_count') ?? 1));

        return [
            'totalProducts' => $total,
            'checks' => [
                ['label' => '前台在售商品占比', 'count' => $active, 'total' => $total, 'pct' => $pct($active), 'color' => 'bg-sky-500'],
                ['label' => '中英双语完整度', 'count' => $bilingual, 'total' => $total, 'pct' => $pct($bilingual), 'color' => 'bg-indigo-500'],
                ['label' => '库存充足（高于预警线）', 'count' => $healthyStock, 'total' => $total, 'pct' => $pct($healthyStock), 'color' => 'bg-emerald-500'],
                ['label' => '商品主图覆盖率', 'count' => $withImages, 'total' => $total, 'pct' => $pct($withImages), 'color' => 'bg-amber-500'],
            ],
            'categories' => $categories,
            'maxCatCount' => $maxCatCount,
        ];
    }
}
