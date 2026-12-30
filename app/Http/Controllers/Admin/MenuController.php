<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\MenuRequest;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProjectCase;
use App\Support\MainMenu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 内容管理 → 导航菜单：前台顶部的主导航（最多三级），整个菜单一起编辑和保存。
 */
class MenuController extends AdminController
{
    /**
     * 「添加菜单」弹窗第 1 步的类型：名称、图标、一句说明。group 只提供「顶部导航页面」。
     */
    private const TYPE_INFO = [
        'route' => ['label' => '内置页面', 'icon' => 'home', 'hint' => '产品中心、工程案例、在线报价、博客等固定页面'],
        'category' => ['label' => '商品分类', 'icon' => 'folder', 'hint' => '链接到某个分类，可自动带出它的子分类'],
        'page' => ['label' => '页面', 'icon' => 'doc', 'hint' => '关于我们、联系我们等内容页面'],
        'product' => ['label' => '商品', 'icon' => 'bag', 'hint' => '直接链接到某个商品'],
        'project' => ['label' => '工程案例', 'icon' => 'grid', 'hint' => '链接到某个工程案例'],
        'link' => ['label' => '自定义网址', 'icon' => 'link', 'hint' => '站内路径或其他网站的网址，例如 PDF 目录'],
        'group' => ['label' => '顶部导航页面（自动）', 'icon' => 'layers', 'hint' => '页面管理里勾选了「显示在顶部导航」的页面，自动更新'],
    ];

    public function edit(): View|RedirectResponse
    {
        $this->authorize('viewAny', MenuItem::class);

        if (! MainMenu::installed()) {
            return redirect()->route('admin.dashboard')->with('error', '导航菜单的数据表还没有创建，请在服务器上运行 php artisan migrate。');
        }

        $items = MenuItem::query()->orderBy('sort_order')->orderBy('id')->get();

        // 表为空时（例如全部删除后）显示默认菜单，保存后才写入
        $rows = $items->isEmpty()
            ? array_map(fn (array $row) => [...$this->blankRow(), ...$row, 'depth' => 0], MainMenu::defaultRows())
            : $this->flatten($items->groupBy(fn (MenuItem $item) => (int) $item->parent_id), 0, 0);

        return view('admin.menu.edit', [
            'items' => $rows,
            'options' => $this->options(),
            'readonly' => ! $this->admin()->can('update', MenuItem::class),
        ]);
    }

    public function update(MenuRequest $request): RedirectResponse
    {
        $rows = $request->menuRows();

        DB::transaction(function () use ($rows): void {
            MenuItem::query()->whereNotNull('parent_id')->delete();
            MenuItem::query()->delete();

            // 每一层最近保存的项，下一层的项挂在它下面
            $parents = [];

            foreach ($rows as $position => $row) {
                $depth = $row['depth'];
                unset($row['depth']);

                $item = MenuItem::query()->create([
                    ...$row,
                    'parent_id' => $depth > 0 ? $parents[$depth - 1] : null,
                    'sort_order' => $position,
                ]);

                $parents[$depth] = $item->id;
            }
        });

        MainMenu::flush();

        return redirect()->route('admin.menu.edit')->with('success', '导航菜单已保存。');
    }

    public function reset(): RedirectResponse
    {
        $this->authorize('update', MenuItem::class);

        DB::transaction(fn () => MainMenu::reset());

        return redirect()->route('admin.menu.edit')->with('success', '已恢复默认导航菜单。');
    }

    /**
     * 树 → 按显示顺序的扁平列表（带 depth），编辑器用。超过三级的项不显示（保存时去掉）。
     *
     * @param  Collection<int, Collection<int, MenuItem>>  $byParent
     * @return list<array<string, mixed>>
     */
    private function flatten(Collection $byParent, int $parentId, int $depth): array
    {
        if ($depth >= MenuItem::MAX_DEPTH) {
            return [];
        }

        $rows = [];

        foreach ($byParent->get($parentId, collect()) as $item) {
            $rows[] = [
                'depth' => $depth,
                'type' => $item->type,
                'target_id' => $item->target_id,
                'route_key' => $item->route_key,
                'label' => $item->label,
                'label_zh' => $item->label_zh,
                'url' => $item->url,
                'open_new_tab' => $item->open_new_tab,
                'auto_children' => $item->auto_children,
                'dropdown' => $item->dropdown ?: 'list',
                'is_active' => $item->is_active,
            ];

            array_push($rows, ...$this->flatten($byParent, (int) $item->id, $depth + 1));
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function blankRow(): array
    {
        return ['type' => 'link', 'target_id' => null, 'route_key' => null, 'label' => null, 'label_zh' => null, 'url' => null, 'open_new_tab' => false, 'auto_children' => false, 'dropdown' => 'list', 'is_active' => true];
    }

    /**
     * 编辑器需要的数据：类型说明（添加弹窗）、内置页面、各类型可选的目标（带前台网址和不显示的原因）、
     * 启用的分类树和顶部导航页面（实时预览用）。名称用前台默认语言（英文）。
     *
     * @return array<string, mixed>
     */
    private function options(): array
    {
        $categories = Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug', 'parent_id', 'is_active']);
        $byParent = $categories->groupBy(fn (Category $c) => (int) $c->parent_id);

        // 分类：按树形顺序的扁平列表（level 用于缩进），停用的父分类下面的子分类也不显示
        $categoryOptions = [];
        $walk = function (int $parentId, int $level, bool $parentActive) use (&$walk, $byParent, &$categoryOptions): void {
            foreach ($byParent->get($parentId, collect()) as $category) {
                $active = $parentActive && $category->is_active;
                $categoryOptions[] = [
                    'value' => $category->id,
                    'label' => $category->name,
                    'level' => $level,
                    'url' => route('categories.show', $category, false),
                    'reason' => $category->is_active ? ($active ? null : '上级分类已停用') : '分类已停用',
                ];
                $walk((int) $category->id, $level + 1, $active);
            }
        };
        $walk(0, 0, true);

        // 预览用：启用的分类树（前台实际显示的）
        $tree = function (int $parentId) use (&$tree, $byParent): array {
            return $byParent->get($parentId, collect())
                ->filter(fn (Category $c) => $c->is_active)
                ->map(fn (Category $c) => ['id' => $c->id, 'label' => $c->name, 'children' => $tree((int) $c->id)])
                ->values()->all();
        };

        return [
            'types' => self::TYPE_INFO,
            'routes' => collect(MenuItem::ROUTES)->map(fn (array $route) => [
                'label' => $route[3],
                'default' => $route[0],
                'url' => route($route[1], [], false),
            ])->all(),
            'groups' => MenuItem::GROUPS,
            'dropdowns' => MenuItem::DROPDOWNS,
            'targets' => [
                'category' => $categoryOptions,
                'page' => Page::query()->orderBy('title')->get(['id', 'title', 'slug', 'is_published'])
                    ->map(fn (Page $p) => ['value' => $p->id, 'label' => $p->title, 'url' => route('pages.show', $p, false), 'reason' => $p->is_published ? null : '页面未发布'])->all(),
                'product' => Product::query()->orderBy('name')->get(['id', 'name', 'slug', 'is_active'])
                    ->map(fn (Product $p) => ['value' => $p->id, 'label' => $p->name, 'url' => route('products.show', $p, false), 'reason' => $p->is_active ? null : '商品已下架'])->all(),
                'project' => ProjectCase::query()->ordered()->get(['id', 'title', 'slug', 'is_active'])
                    ->map(fn (ProjectCase $p) => ['value' => $p->id, 'label' => $p->title, 'url' => route('projects.show', $p, false), 'reason' => $p->is_active ? null : '案例已停用'])->all(),
            ],
            'categoryTree' => $tree(0),
            'headerPages' => Page::query()->published()->where('show_in_header', true)->orderBy('sort_order')->orderBy('title')->pluck('title')->all(),
            'maxItems' => MenuItem::MAX_ITEMS,
            'maxDepth' => MenuItem::MAX_DEPTH,
        ];
    }
}
