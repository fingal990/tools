<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\TogglesFields;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Admin\HasManySync;
use App\Support\Admin\ListQuery;
use App\Support\Money;
use App\Support\StoreSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductController extends AdminController
{
    use TogglesFields;

    public function index(Request $request, StoreSettings $settings): View
    {
        $this->authorize('viewAny', Product::class);

        $threshold = $settings->lowStockThreshold();
        $tabs = [
            'all' => ['全部商品', fn (Builder $q) => $q],
            'active' => ['在售中', fn (Builder $q) => $q->where('is_active', true)],
            'featured' => ['首页精选', fn (Builder $q) => $q->where('is_featured', true)],
            'low_stock' => ['低库存', fn (Builder $q) => self::lowStock($q, $threshold)],
            'inactive' => ['已下架', fn (Builder $q) => $q->where('is_active', false)],
        ];
        $tab = array_key_exists((string) $request->query('tab'), $tabs) ? (string) $request->query('tab') : 'all';

        $query = Product::query()->with(['brand', 'variants']);
        $tabs[$tab][1]($query);

        $list = ListQuery::for($query, $request)
            ->search(['name', 'name_zh', 'sku'])
            ->filter('brand', fn (Builder $q, mixed $v) => $q->where('brand_id', (int) $v))
            ->filter('category', fn (Builder $q, mixed $v) => $q->whereHas('categories', fn ($c) => $c->whereKey((int) $v)))
            ->sorts(['updated' => 'updated_at', 'name' => 'name', 'price' => 'price', 'stock' => 'quantity'], default: 'updated', defaultDirection: 'desc');

        return view('admin.products.index', [
            'products' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'tabs' => collect($tabs)->map(fn (array $t) => [$t[0], $t[1](Product::query())->count()])->all(),
            'threshold' => $threshold,
            'stats' => [
                'total' => Product::query()->count(),
                'active' => Product::query()->where('is_active', true)->count(),
                'units' => (int) Product::query()->whereDoesntHave('variants')->sum('quantity') + (int) ProductVariant::query()->sum('quantity'),
                'low' => self::lowStock(Product::query(), $threshold)->count(),
            ],
            'brands' => Brand::query()->orderBy('name')->pluck('name', 'id'),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name', 'name_zh']),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Product::class);

        return $this->studio(new Product(['is_active' => true, 'quantity' => 0, 'images' => []]));
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = DB::transaction(function () use ($request): Product {
            $product = Product::query()->create($request->productData());
            $product->categories()->sync($request->categoryIds());
            HasManySync::sync($product->variants(), $request->variantRows());

            return $product;
        });

        return redirect()->route('admin.products.edit', $product)->with('success', '商品已创建。');
    }

    public function edit(Product $product): View
    {
        $this->authorize('update', $product);

        return $this->studio($product->load(['variants', 'categories']));
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        DB::transaction(function () use ($request, $product): void {
            $product->update($request->productData());
            $product->categories()->sync($request->categoryIds());
            HasManySync::sync($product->variants(), $request->variantRows());
        });

        return redirect()->route('admin.products.edit', $product)->with('success', '商品已保存。');
    }

    public function toggle(Request $request, Product $product): JsonResponse
    {
        $this->authorize('update', $product);

        return $this->toggleField($request, $product, ['is_active', 'is_featured']);
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        $product->delete();

        return redirect()->route('admin.products.index')->with('success', '商品已删除。');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', Product::class);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        $products = Product::query()->whereKey($ids)->get();
        $products->each->delete();

        return redirect()->route('admin.products.index')->with('success', "已删除 {$products->count()} 个商品。");
    }

    /**
     * 自身库存低（没有规格时），或者有规格库存低。
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public static function lowStock(Builder $query, int $threshold): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $own) => $own->whereDoesntHave('variants')->where('quantity', '<=', $threshold))
            ->orWhereHas('variants', fn (Builder $v) => $v->where('quantity', '<=', $threshold)));
    }

    private function studio(Product $product): View
    {
        $variants = $product->exists
            ? $product->variants->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'name' => $v->name,
                'name_zh' => $v->name_zh,
                'sku' => $v->sku,
                'price' => $v->price === null ? null : number_format($v->price / 100, 2, '.', ''),
                'quantity' => $v->quantity,
                'options' => collect($v->options ?? [])->map(fn ($value, $key) => ['key' => (string) $key, 'value' => (string) $value])->values()->all(),
            ])->all()
            : [];

        // 校验失败返回时用提交的内容
        $variants = array_map(fn (array $row) => [
            ...$row,
            'options' => array_values((array) ($row['options'] ?? [])),
        ], array_values(old('variants', $variants)));

        return view('admin.products.studio', [
            'product' => $product,
            'variantRows' => $variants,
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name', 'name_zh'])
                ->mapWithKeys(fn (Brand $b) => [$b->id => $b->name_zh ? "{$b->name_zh} / {$b->name}" : $b->name])->all(),
            'categoryOptions' => Category::query()->orderBy('name')->get(['id', 'name', 'name_zh'])
                ->mapWithKeys(fn (Category $c) => [$c->id => $c->name_zh ? "{$c->name_zh} / {$c->name}" : $c->name])->all(),
            'price' => $product->price === null ? null : Money::fromCents($product->price),
        ]);
    }
}
