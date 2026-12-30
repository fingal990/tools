<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * 分类列表拖动排序后保存的整棵树：items[序号][id]、items[序号][depth]，按显示顺序。
 * 一项的上级是它前面最近的、depth 小一级的项。必须包含全部分类，层级不能跳。
 */
class CategoryTreeRequest extends FormRequest
{
    public const MAX_DEPTH = 50;

    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('update', Category::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'max:10000'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.depth' => ['required', 'integer', 'min:0', 'max:'.(self::MAX_DEPTH - 1)],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $items = array_values((array) $this->input('items'));
            $submitted = array_map(fn ($row) => (int) $row['id'], $items);
            $existing = Category::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
            sort($submitted);
            sort($existing);

            if ($submitted !== $existing) {
                $validator->errors()->add('items', '分类列表已经变化（可能有人新增或删除了分类），请刷新页面后重新调整。');

                return;
            }

            $previous = -1;

            foreach ($items as $row) {
                $depth = (int) $row['depth'];

                if ($depth > $previous + 1) {
                    $validator->errors()->add('items', '分类层级不连续，请刷新页面后重试。');

                    return;
                }

                $previous = $depth;
            }
        }];
    }

    /**
     * 每个分类的上级和在同级里的位置。
     *
     * @return list<array{id: int, parent_id: int|null, sort_order: int}>
     */
    public function treeRows(): array
    {
        $parents = [];
        $positions = [];
        $rows = [];

        foreach (array_values((array) $this->input('items')) as $row) {
            $id = (int) $row['id'];
            $depth = (int) $row['depth'];
            $parentId = $depth > 0 ? $parents[$depth - 1] : null;
            $key = (int) $parentId;
            $positions[$key] = ($positions[$key] ?? -1) + 1;

            $rows[] = ['id' => $id, 'parent_id' => $parentId, 'sort_order' => min(65535, $positions[$key])];
            $parents[$depth] = $id;
        }

        return $rows;
    }
}
