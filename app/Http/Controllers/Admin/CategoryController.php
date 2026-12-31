<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\TogglesFields;
use App\Http\Requests\Admin\CategoryRequest;
use App\Http\Requests\Admin\CategoryTreeRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\SpecTemplate;
use App\Support\Admin\CategoryTree;
use App\Support\MainMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class CategoryController extends AdminController
{
    use TogglesFields;

    /**
     * 分类树：拖动调整顺序和层级，点「保存排序」后提交整棵树（tree()）。
     */
    public function index(): View
    {
        $this->authorize('viewAny', Category::class);

        $admin = $this->admin();
        $canViewProducts = $admin->can('viewAny', Product::class);
        $categories = CategoryTree::query()->with('specTemplate:id,name')->withCount('products')->get();

        $items = array_map(function (array $row) use ($canViewProducts): array {
            /** @var Category $category */
            $category = $row['category'];

            return [
                // 没选模板的分类沿用上级的（前端按当前的树计算，拖动后也对）
                'template' => $category->specTemplate?->name,
                'id' => $category->id,
                'depth' => $row['depth'],
                'name' => $category->name_zh ?: $category->name,
                'sub' => $category->name_zh ? $category->name : '',
                'slug' => $category->slug,
                'image' => $category->image ? Storage::disk('public')->url($category->image) : null,
                'products' => (int) $category->products_count,
                'active' => (bool) $category->is_active,
                'hidden_by_parent' => $row['hidden_by_parent'],
                'edit_url' => route('admin.categories.edit', $category),
                'toggle_url' => route('admin.categories.toggle', $category),
                'destroy_url' => route('admin.categories.destroy', $category),
                'child_url' => route('admin.categories.create', ['parent' => $category->id]),
                'products_url' => $canViewProducts ? route('admin.products.index', ['category' => $category->id]) : null,
                'front_url' => $category->is_active ? route('categories.show', $category) : null,
            ];
        }, CategoryTree::flatten($categories));

        return view('admin.categories.index', [
            'items' => $items,
            'canCreate' => $admin->can('create', Category::class),
            'canUpdate' => $admin->can('update', Category::class),
            'canDelete' => $admin->can('deleteAny', Category::class),
        ]);
    }

    /**
     * 保存拖动后的树：只更新上级或位置有变化的分类（分类 id 被商品、菜单和统计引用，不能删除重建）。
     */
    public function tree(CategoryTreeRequest $request): RedirectResponse
    {
        $rows = $request->treeRows();
        $current = Category::query()->get(['id', 'parent_id', 'sort_order'])->keyBy('id');
        $changed = 0;

        DB::transaction(function () use ($rows, $current, &$changed): void {
            foreach ($rows as $row) {
                $category = $current->get($row['id']);
                $parentId = $category->parent_id === null ? null : (int) $category->parent_id;

                if ($parentId === $row['parent_id'] && (int) $category->sort_order === $row['sort_order']) {
                    continue;
                }

                Category::query()->whereKey($row['id'])->update(['parent_id' => $row['parent_id'], 'sort_order' => $row['sort_order']]);
                $changed++;
            }
        });

        // 批量 update 不触发模型事件，前台菜单缓存要手动清掉
        MainMenu::flush();

        return redirect()->route('admin.categories.index')
            ->with('success', $changed > 0 ? "分类结构已保存，{$changed} 个分类调整了位置。" : '分类结构没有变化。');
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Category::class);

        $parent = $request->filled('parent') ? Category::query()->find((int) $request->query('parent')) : null;

        return $this->form(new Category(['is_active' => true, 'parent_id' => $parent?->id]));
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        $category = Category::query()->create($request->categoryData());

        if ($request->boolean('_continue')) {
            return redirect()->route('admin.categories.create', array_filter(['parent' => $category->parent_id]))
                ->with('success', "分类「{$category->name}」已添加，继续添加下一个。");
        }

        return redirect()->route('admin.categories.index')->with('success', '分类已添加。');
    }

    public function edit(Category $category): View
    {
        $this->authorize('view', $category);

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
        // 上级分类选项：按层级缩进显示，排除自己和子孙分类
        $excluded = $category->exists ? $category->descendantIds() : [];

        return view('admin.categories.form', [
            'category' => $category,
            'parentOptions' => CategoryTree::options($excluded),
            'templateOptions' => SpecTemplate::options(),
            'inheritedTemplate' => $category->parent_id ? Category::query()->find($category->parent_id)?->effectiveTemplate() : null,
            'productCount' => $category->exists ? $category->products()->count() : 0,
            // 侧栏「下属子分类」和删除确认框里的子分类数（只算直接子分类）
            'children' => $category->exists ? $category->children()->get(['id', 'parent_id', 'name', 'name_zh']) : collect(),
            'canViewProducts' => $this->admin()->can('viewAny', Product::class),
        ]);
    }
}
