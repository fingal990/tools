<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\TogglesFields;
use App\Http\Requests\Admin\CategoryRequest;
use App\Models\Category;
use App\Support\Admin\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CategoryController extends AdminController
{
    use TogglesFields;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Category::class);

        $list = ListQuery::for(Category::query()->with('parent')->withCount('products'), $request)
            ->search(['name', 'name_zh', 'slug'])
            ->filter('parent', fn (Builder $q, mixed $v) => $v === 'top' ? $q->whereNull('parent_id') : $q->where('parent_id', (int) $v))
            ->filter('active', fn (Builder $q, mixed $v) => $q->where('is_active', $v === 'yes'))
            ->sorts(['sort' => 'sort_order', 'name' => 'name', 'products' => 'products_count'], default: 'sort');

        return view('admin.categories.index', [
            'categories' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'parents' => Category::query()->whereHas('children')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Category::class);

        return $this->form(new Category(['is_active' => true, 'sort_order' => 0]));
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        Category::query()->create($request->categoryData());

        return redirect()->route('admin.categories.index')->with('success', '分类已添加。');
    }

    public function edit(Category $category): View
    {
        $this->authorize('update', $category);

        return $this->form($category);
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->categoryData());

        return redirect()->route('admin.categories.edit', $category)->with('success', '分类已保存。');
    }

    public function toggle(Request $request, Category $category): JsonResponse
    {
        $this->authorize('update', $category);

        return $this->toggleField($request, $category, ['is_active']);
    }

    public function destroy(Category $category): RedirectResponse
    {
        $this->authorize('delete', $category);

        $category->delete();

        return redirect()->route('admin.categories.index')->with('success', '分类已删除。');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', Category::class);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        $categories = Category::query()->whereKey($ids)->get();
        $categories->each->delete();

        return redirect()->route('admin.categories.index')->with('success', "已删除 {$categories->count()} 个分类。");
    }

    private function form(Category $category): View
    {
        $excluded = $category->exists ? $category->descendantIds() : [];

        // 上级分类选项：按层级缩进显示，排除自己和子孙分类
        $all = Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'parent_id', 'name', 'name_zh']);
        $options = [];
        $walk = function (?int $parentId, int $depth) use (&$walk, &$options, $all, $excluded): void {
            foreach ($all->where('parent_id', $parentId) as $item) {
                if (in_array($item->id, $excluded, true)) {
                    continue;
                }

                $options[$item->id] = str_repeat('— ', $depth).($item->name_zh ? "{$item->name_zh} / {$item->name}" : $item->name);
                $walk($item->id, $depth + 1);
            }
        };
        $walk(null, 0);

        return view('admin.categories.form', ['category' => $category, 'parentOptions' => $options]);
    }
}
