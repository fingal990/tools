<?php

namespace App\Support;

use App\Http\Middleware\SetStorefrontLocale;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProjectCase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use PDOException;

/**
 * Storefront main menu built from menu_items (edited in 内容管理 → 导航菜单).
 *
 * A node: ['label', 'url', 'new_tab', 'patterns' (route patterns for highlighting), 'children',
 * 'dropdown' (MenuItem::DROPDOWNS, only top-level items can be "mega"), and with includeHidden also
 * 'hidden' (reason), 'type' and 'auto' (lists categories automatically)]. Items whose target was
 * deleted or taken off the storefront are left out. Menus deeper than MenuItem::MAX_DEPTH are cut.
 *
 * "Products" with auto_children lists every active top-level category (level 2) and their
 * sub-categories (level 3), after the items added by hand.
 */
class MainMenu
{
    public const CACHE_KEY = 'storefront.main-menu';

    /**
     * Visible menu for the current locale (cached), or every item with the reason it is hidden (admin preview).
     *
     * @return list<array<string, mixed>>
     */
    public function tree(bool $includeHidden = false): array
    {
        if ($includeHidden) {
            // The admin preview shows what visitors see by default, not the admin's Chinese locale.
            $locale = app()->getLocale();
            app()->setLocale(Locales::storefront()[0]);

            try {
                return $this->build(true);
            } finally {
                app()->setLocale($locale);
            }
        }

        try {
            return Cache::remember(self::CACHE_KEY.'.'.app()->getLocale(), now()->addHour(), fn () => $this->build(false));
        } catch (QueryException|PDOException) {
            return [];
        }
    }

    /**
     * The menu_items table exists (false until `php artisan migrate` has run after an upgrade).
     */
    public static function installed(): bool
    {
        try {
            return Schema::hasTable((new MenuItem)->getTable());
        } catch (QueryException|PDOException) {
            return false;
        }
    }

    public static function flush(): void
    {
        foreach (SetStorefrontLocale::SUPPORTED_LOCALES as $locale) {
            Cache::forget(self::CACHE_KEY.'.'.$locale);
        }
    }

    /**
     * Menu rows as in a fresh install: Products opens a category mega menu with every category.
     *
     * @return list<array<string, mixed>>
     */
    public static function defaultRows(): array
    {
        return [
            ['type' => 'route', 'route_key' => 'products', 'auto_children' => true, 'dropdown' => 'mega'],
            ['type' => 'route', 'route_key' => 'projects'],
            ['type' => 'route', 'route_key' => 'quote'],
            ['type' => 'route', 'route_key' => 'blog'],
            ['type' => 'group', 'route_key' => 'header_pages'],
        ];
    }

    /**
     * Replaces the saved menu with the default one.
     */
    public static function reset(): void
    {
        MenuItem::query()->delete();

        foreach (self::defaultRows() as $position => $row) {
            MenuItem::query()->create([...$row, 'is_active' => true, 'sort_order' => $position]);
        }

        self::flush();
    }

    /**
     * Highlight a node when the current page is it or one of its children.
     *
     * @param  array<string, mixed>  $node
     */
    public static function isActive(array $node): bool
    {
        if (! empty($node['patterns'])) {
            if (request()->routeIs(...$node['patterns'])) {
                return true;
            }
        } elseif (filled($node['url'] ?? null) && ! str_starts_with((string) $node['url'], '#')) {
            $path = parse_url((string) $node['url'], PHP_URL_PATH) ?: '/';
            $host = parse_url((string) $node['url'], PHP_URL_HOST);

            if (($host === null || $host === request()->getHost()) && rtrim($path, '/') === rtrim('/'.request()->path(), '/')) {
                return true;
            }
        }

        foreach ($node['children'] ?? [] as $child) {
            if (self::isActive($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function build(bool $includeHidden): array
    {
        $items = MenuItem::query()->orderBy('sort_order')->orderBy('id')->get();

        if ($items->isEmpty()) {
            $items = collect(self::defaultRows())->map(fn (array $row, int $i) => (new MenuItem([...$row, 'is_active' => true, 'sort_order' => $i]))->forceFill(['id' => -1 - $i]));
        }

        $context = $this->context($items, $includeHidden);

        return $this->nodes($items->groupBy(fn (MenuItem $item) => (int) $item->parent_id), 0, 1, $context, $includeHidden);
    }

    /**
     * Everything the menu points at, loaded in a few queries. On the storefront the pages come
     * from Page::menus() (cached, shared with the footer), so they are not queried again.
     *
     * @param  Collection<int, MenuItem>  $items
     * @return array<string, mixed>
     */
    private function context(Collection $items, bool $includeHidden): array
    {
        $ids = fn (string $type) => $items->where('type', $type)->pluck('target_id')->filter()->unique()->values()->all();
        $find = fn (string $model, string $type) => $ids($type) === []
            ? collect()
            : $model::query()->whereIn('id', $ids($type))->get()->keyBy('id');

        $publishedPages = $includeHidden ? null : Page::menus();

        return [
            // All categories: needed for automatic sub-categories and the "all categories" group.
            'categories' => Category::query()->orderBy('sort_order')->orderBy('name')->get(),
            // The storefront only shows published pages; the admin preview also lists unpublished ones.
            'pages' => $publishedPages !== null ? $publishedPages['published']->keyBy('id') : $find(Page::class, 'page'),
            'headerPages' => $publishedPages !== null
                ? $publishedPages['header']
                : Page::query()->published()->where('show_in_header', true)->orderBy('sort_order')->orderBy('title')->get(),
            'products' => $find(Product::class, 'product'),
            'projects' => $find(ProjectCase::class, 'project'),
        ];
    }

    /**
     * @param  Collection<int, Collection<int, MenuItem>>  $byParent
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function nodes(Collection $byParent, int $parentId, int $depth, array $context, bool $includeHidden): array
    {
        $nodes = [];

        foreach ($byParent->get($parentId, collect()) as $item) {
            if ($depth > MenuItem::MAX_DEPTH) {
                break;
            }

            if ($item->type === 'group') {
                foreach ($this->group($item, $depth, $context) as $node) {
                    $nodes[] = $includeHidden ? [...$node, 'hidden' => null, 'type' => 'group', 'auto' => false] : $node;
                }

                if ($includeHidden && ! $item->is_active) {
                    $nodes[] = ['label' => MenuItem::GROUPS[$item->route_key] ?? (string) $item->route_key, 'url' => null, 'new_tab' => false, 'patterns' => [], 'children' => [], 'dropdown' => 'list', 'hidden' => '已停用', 'type' => 'group', 'auto' => false];
                }

                continue;
            }

            [$node, $reason] = $this->resolve($item, $context);
            $reason ??= $item->is_active ? null : '已停用';

            if ($reason !== null && ! $includeHidden) {
                continue;
            }

            $children = $this->nodes($byParent, (int) $item->id, $depth + 1, $context, $includeHidden);

            if ($item->type === 'category' && $item->auto_children && isset($node['category'])) {
                $children = [...$children, ...$this->categoryChildren($node['category'], $depth + 1, $context)];
            }

            if (self::listsAllCategories($item)) {
                $children = [...$children, ...$this->topCategories($depth + 1, $context)];
            }

            unset($node['category']);
            $node['children'] = $children;
            $node['dropdown'] = $depth === 1 && $item->dropdown === 'mega' ? 'mega' : 'list';

            if ($includeHidden) {
                $node['hidden'] = $reason;
                $node['type'] = $item->type;
                $node['auto'] = (bool) $item->auto_children && ($item->type === 'category' || self::listsAllCategories($item));
            }

            $nodes[] = $node;
        }

        return $nodes;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function group(MenuItem $item, int $depth, array $context): array
    {
        if (! $item->is_active) {
            return [];
        }

        return match ($item->route_key) {
            'categories' => $this->topCategories($depth, $context),
            'header_pages' => $context['headerPages']
                ->map(fn (Page $p) => ['label' => (string) $p->localized('title'), 'url' => route('pages.show', $p), 'new_tab' => false, 'patterns' => [], 'children' => [], 'dropdown' => 'list'])
                ->values()->all(),
            default => [],
        };
    }

    /**
     * The built-in "Products" page set to list every category automatically.
     */
    public static function listsAllCategories(MenuItem $item): bool
    {
        return $item->type === 'route' && $item->route_key === 'products' && (bool) $item->auto_children;
    }

    /**
     * Every active top-level category with its active sub-categories, starting at $depth.
     *
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function topCategories(int $depth, array $context): array
    {
        if ($depth > MenuItem::MAX_DEPTH) {
            return [];
        }

        return $context['categories']
            ->filter(fn (Category $c) => $c->is_active && $c->parent_id === null)
            ->map(fn (Category $c) => [...$this->categoryNode($c), 'children' => $this->categoryChildren($c, $depth + 1, $context)])
            ->values()->all();
    }

    /**
     * Active sub-categories, down to the menu depth limit.
     *
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function categoryChildren(Category $category, int $depth, array $context): array
    {
        if ($depth > MenuItem::MAX_DEPTH) {
            return [];
        }

        return $context['categories']
            ->filter(fn (Category $c) => $c->is_active && $c->parent_id === $category->id)
            ->map(fn (Category $c) => [...$this->categoryNode($c), 'children' => $this->categoryChildren($c, $depth + 1, $context)])
            ->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function categoryNode(Category $category): array
    {
        return ['label' => (string) $category->localized('name'), 'url' => route('categories.show', $category), 'new_tab' => false, 'patterns' => [], 'dropdown' => 'list'];
    }

    /**
     * Node for one item, and why it is hidden (null when shown).
     *
     * @param  array<string, mixed>  $context
     * @return array{0: array<string, mixed>, 1: string|null}
     */
    private function resolve(MenuItem $item, array $context): array
    {
        $label = $item->localized('label');
        $node = ['label' => '', 'url' => null, 'new_tab' => (bool) $item->open_new_tab, 'patterns' => []];
        $named = fn (?string $default) => filled($label) ? (string) $label : (string) $default;

        switch ($item->type) {
            case 'route':
                $route = MenuItem::ROUTES[$item->route_key] ?? null;

                if (! $route) {
                    return [[...$node, 'label' => $named($item->route_key)], '内置页面不存在'];
                }

                return [[...$node, 'label' => $named(__($route[0])), 'url' => route($route[1]), 'patterns' => $route[2]], null];

            case 'category':
                $category = $context['categories']->firstWhere('id', $item->target_id);

                if (! $category) {
                    return [[...$node, 'label' => $named('#'.$item->target_id)], '分类已删除'];
                }

                // A disabled parent hides its sub-categories on the storefront too.
                $reason = $category->is_active ? null : '分类已停用';

                return [[...$node, 'label' => $named($category->localized('name')), 'url' => route('categories.show', $category), 'category' => $category], $reason];

            case 'page':
                $page = $context['pages']->get($item->target_id);

                if (! $page) {
                    return [[...$node, 'label' => $named('#'.$item->target_id)], '页面已删除'];
                }

                // On the storefront the pages come from Page::menus(), which only holds published pages
                // (without the is_published column); a page missing there counts as deleted/unpublished.
                return [[...$node, 'label' => $named($page->localized('title')), 'url' => route('pages.show', $page)], $page->getAttribute('is_published') === false ? '页面未发布' : null];

            case 'product':
                $product = $context['products']->get($item->target_id);

                if (! $product) {
                    return [[...$node, 'label' => $named('#'.$item->target_id)], '商品已删除'];
                }

                return [[...$node, 'label' => $named($product->localized('name')), 'url' => route('products.show', $product)], $product->is_active ? null : '商品已下架'];

            case 'project':
                $project = $context['projects']->get($item->target_id);

                if (! $project) {
                    return [[...$node, 'label' => $named('#'.$item->target_id)], '案例已删除'];
                }

                return [[...$node, 'label' => $named($project->localized('title')), 'url' => route('projects.show', $project)], $project->is_active ? null : '案例已停用'];

            case 'link':
                return [[...$node, 'label' => $named($item->url), 'url' => $item->url], filled($item->url) ? null : '没有网址'];
        }

        return [[...$node, 'label' => $named($item->type)], '未知类型'];
    }
}
