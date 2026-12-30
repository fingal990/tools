<?php

namespace App\Support\Admin;

use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * 后台用的分类树：按前台顺序（sort_order、名称）展开成带层级的扁平列表。
 * 分类列表（拖动排序）、分类表单的上级分类、商品的分类选择都用它。
 */
final class CategoryTree
{
    /**
     * 树形顺序的分类和层级（0 = 顶级）。$exclude 里的分类连同它们的子分类一起跳过。
     * 上级不存在的分类（数据异常）排在最后，当作顶级。
     *
     * $categories 要先按 sort_order、name 排好（和前台一样用数据库排序，见 query()）。
     *
     * @param  Collection<int, Category>  $categories
     * @param  list<int>  $exclude
     * @return list<array{category: Category, depth: int, hidden_by_parent: bool}>
     */
    public static function flatten(Collection $categories, array $exclude = []): array
    {
        $sorted = $categories->values();
        $byParent = $sorted->groupBy(fn (Category $c) => (int) $c->parent_id);
        $excluded = array_flip($exclude);
        $rows = [];
        $seen = [];

        $walk = function (int $parentId, int $depth, bool $parentActive) use (&$walk, &$rows, &$seen, $byParent, $excluded): void {
            foreach ($byParent->get($parentId, collect()) as $category) {
                if (isset($seen[$category->id]) || isset($excluded[$category->id])) {
                    continue;
                }

                $seen[$category->id] = true;
                $rows[] = ['category' => $category, 'depth' => $depth, 'hidden_by_parent' => $category->is_active && ! $parentActive];
                $walk((int) $category->id, $depth + 1, $parentActive && $category->is_active);
            }
        };

        $walk(0, 0, true);

        foreach ($sorted as $category) {
            if (! isset($seen[$category->id]) && ! isset($excluded[$category->id])) {
                $seen[$category->id] = true;
                $rows[] = ['category' => $category, 'depth' => 0, 'hidden_by_parent' => false];
                $walk((int) $category->id, 1, (bool) $category->is_active);
            }
        }

        return $rows;
    }

    /**
     * 下拉选项：id => 「— — 中文名 / English」，按树形顺序缩进。
     *
     * @param  list<int>  $exclude
     * @return array<int, string>
     */
    public static function options(array $exclude = []): array
    {
        $options = [];

        foreach (self::flatten(self::query()->get(['id', 'parent_id', 'name', 'name_zh', 'sort_order', 'is_active']), $exclude) as $row) {
            $category = $row['category'];
            $options[$category->id] = str_repeat('— ', $row['depth']).self::label($category);
        }

        return $options;
    }

    /**
     * 和前台一样的排序。
     *
     * @return Builder<Category>
     */
    public static function query(): Builder
    {
        return Category::query()->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    public static function label(Category $category): string
    {
        return $category->name_zh ? "{$category->name_zh} / {$category->name}" : (string) $category->name;
    }
}
