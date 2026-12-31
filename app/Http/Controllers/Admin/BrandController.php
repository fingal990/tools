<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\TogglesFields;
use App\Http\Requests\Admin\BrandRequest;
use App\Models\Brand;
use App\Models\Product;
use App\Support\Admin\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BrandController extends AdminController
{
    use TogglesFields;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Brand::class);

        $list = ListQuery::for(Brand::query()->withCount('products'), $request)
            ->search(['name', 'name_zh', 'slug'])
            ->filter('active', fn (Builder $q, mixed $v) => $q->where('is_active', $v === 'yes'))
            ->sorts(['name' => 'name', 'products' => 'products_count', 'created' => 'created_at'], default: 'name');

        return view('admin.brands.index', [
            'brands' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Brand::class);

        return view('admin.brands.form', ['brand' => new Brand(['is_active' => true])]);
    }

    public function store(BrandRequest $request): RedirectResponse
    {
        Brand::query()->create($request->brandData());

        return redirect()->route('admin.brands.index')->with('success', '品牌已添加。');
    }

    public function edit(Brand $brand): View
    {
        $this->authorize('view', $brand);

        return view('admin.brands.form', [
            'brand' => $brand,
            'productCount' => $brand->products()->count(),
            'canViewProducts' => $this->admin()->can('viewAny', Product::class),
        ]);
    }

    public function update(BrandRequest $request, Brand $brand): RedirectResponse
    {
        $brand->update($request->brandData());

        return redirect()->route('admin.brands.edit', $brand)->with('success', '品牌已保存。');
    }

    public function toggle(Request $request, Brand $brand): JsonResponse
    {
        $this->authorize('update', $brand);

        return $this->toggleField($request, $brand, ['is_active']);
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        $this->authorize('delete', $brand);

        $brand->delete();

        return redirect()->route('admin.brands.index')->with('success', '品牌已删除，原来属于它的商品不受影响。');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', Brand::class);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        $count = 0;
        Brand::query()->whereKey($ids)->get()->each(function (Brand $brand) use (&$count): void {
            $brand->delete();
            $count++;
        });

        return redirect()->route('admin.brands.index')->with('success', "已删除 {$count} 个品牌。");
    }
}
