<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProjectCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * 导航菜单（整个菜单一起保存）。items 是按显示顺序排列的扁平列表，depth 0–2 表示层级：
 * 每一项的父级是它前面最近的、depth 小一级的项。
 */
class MenuRequest extends FormRequest
{
    /**
     * 需要选择目标的类型 => 目标模型。
     */
    private const TARGETS = [
        'category' => Category::class,
        'page' => Page::class,
        'product' => Product::class,
        'project' => ProjectCase::class,
    ];

    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('update', MenuItem::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['nullable', 'array', 'max:'.MenuItem::MAX_ITEMS],
            'items.*' => ['array'],
            'items.*.depth' => ['required', 'integer', 'min:0', 'max:'.(MenuItem::MAX_DEPTH - 1)],
            'items.*.type' => ['required', Rule::in(array_keys(MenuItem::TYPES))],
            'items.*.target_id' => ['nullable', 'integer', 'min:1'],
            'items.*.route_key' => ['nullable', 'string', 'max:20'],
            'items.*.label' => ['nullable', 'string', 'max:100'],
            'items.*.label_zh' => ['nullable', 'string', 'max:100'],
            // 站内路径（/quote）或 http(s) 网址；不接受 javascript: 等
            'items.*.url' => ['nullable', 'string', 'max:500', 'regex:/^(\/(?!\/)|https?:\/\/)/i'],
            'items.*.open_new_tab' => ['nullable', 'boolean'],
            'items.*.auto_children' => ['nullable', 'boolean'],
            'items.*.dropdown' => ['nullable', Rule::in(array_keys(MenuItem::DROPDOWNS))],
            'items.*.is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * 层级、目标是否存在等跨字段的检查。
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $items = array_values((array) $this->input('items', []));
            $existing = $this->existingTargets($items);
            $previousDepth = -1;
            // 各层最近的父级的类型
            $parents = [];

            foreach ($items as $i => $item) {
                $depth = (int) $item['depth'];
                $type = (string) $item['type'];

                if ($depth > $previousDepth + 1) {
                    $validator->errors()->add("items.{$i}.depth", $i === 0 ? '第一项必须是一级菜单。' : '层级不能跳级：子菜单的上一项必须是它的父级或同级。');
                } elseif ($depth > 0 && ($parents[$depth - 1] ?? null) === 'group') {
                    $validator->errors()->add("items.{$i}.depth", '自动组会展开成多个菜单项，不能有子菜单。');
                }

                $parents[$depth] = $type;
                $previousDepth = $depth;

                if (isset(self::TARGETS[$type])) {
                    $id = (int) ($item['target_id'] ?? 0);

                    if ($id === 0) {
                        $validator->errors()->add("items.{$i}.target_id", '请选择'.MenuItem::TYPES[$type].'。');
                    } elseif (! in_array($id, $existing[$type], true)) {
                        $validator->errors()->add("items.{$i}.target_id", '选择的'.MenuItem::TYPES[$type].'不存在，可能已被删除。');
                    }
                }

                $routeKey = $item['route_key'] ?? null;

                if ($type === 'route' && ! array_key_exists((string) $routeKey, MenuItem::ROUTES)) {
                    $validator->errors()->add("items.{$i}.route_key", '请选择内置页面。');
                }

                if ($type === 'group' && ! array_key_exists((string) $routeKey, MenuItem::GROUPS)) {
                    $validator->errors()->add("items.{$i}.route_key", '请选择自动组。');
                }

                if ($type === 'link') {
                    if (blank($item['url'] ?? null)) {
                        $validator->errors()->add("items.{$i}.url", '请填写网址。');
                    }

                    if (blank($item['label'] ?? null)) {
                        $validator->errors()->add("items.{$i}.label", '自定义网址需要填写菜单名称。');
                    }
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.max' => '菜单最多 '.MenuItem::MAX_ITEMS.' 项。',
            'items.*.url.regex' => '网址请填写站内路径（以 / 开头）或 http(s):// 开头的完整网址。',
            'items.*.depth.max' => '菜单最多 '.MenuItem::MAX_DEPTH.' 级。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'items.*.label' => '菜单名称',
            'items.*.label_zh' => '中文名称',
            'items.*.url' => '网址',
            'items.*.type' => '类型',
            'items.*.depth' => '层级',
            'items.*.dropdown' => '下拉样式',
        ];
    }

    /**
     * 要保存的行（按顺序），每行带 depth；父级由控制器按层级还原。
     *
     * @return list<array<string, mixed>>
     */
    public function menuRows(): array
    {
        $rows = [];

        foreach (array_values((array) $this->validated('items', [])) as $item) {
            $type = (string) $item['type'];

            $rows[] = [
                'depth' => (int) $item['depth'],
                'type' => $type,
                'target_id' => isset(self::TARGETS[$type]) ? (int) $item['target_id'] : null,
                'route_key' => in_array($type, ['route', 'group'], true) ? (string) $item['route_key'] : null,
                // 自动组的名称不显示，不保存
                'label' => $type === 'group' ? null : (filled($item['label'] ?? null) ? trim((string) $item['label']) : null),
                'label_zh' => $type === 'group' ? null : (filled($item['label_zh'] ?? null) ? trim((string) $item['label_zh']) : null),
                'url' => $type === 'link' ? trim((string) $item['url']) : null,
                'open_new_tab' => $type !== 'group' && (bool) ($item['open_new_tab'] ?? false),
                // 分类：自动加入它的子分类；内置页面 Products：自动显示全部商品分类
                'auto_children' => ($type === 'category' || ($type === 'route' && $item['route_key'] === 'products'))
                    && (bool) ($item['auto_children'] ?? false),
                // 只有一级菜单有下拉样式
                'dropdown' => (int) $item['depth'] === 0 && ($item['dropdown'] ?? 'list') === 'mega' ? 'mega' : 'list',
                'is_active' => (bool) ($item['is_active'] ?? true),
            ];
        }

        return $rows;
    }

    /**
     * 每种类型里实际存在的目标 ID。
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<string, list<int>>
     */
    private function existingTargets(array $items): array
    {
        $existing = [];

        foreach (self::TARGETS as $type => $model) {
            $ids = collect($items)->where('type', $type)->pluck('target_id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
            $existing[$type] = $ids === [] ? [] : $model::query()->whereKey($ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return $existing;
    }
}
