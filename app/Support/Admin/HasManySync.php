<?php

namespace App\Support\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 把表单里的子表单行同步到一对多关系：带 id 且属于这条记录的行更新，其余新建，
 * 表单里没有的旧记录删除；sort_order 按提交顺序写入。调用方负责包在事务里。
 */
final class HasManySync
{
    /**
     * @param  HasMany<Model, Model>  $relation
     * @param  list<array<string, mixed>>  $rows
     */
    public static function sync(HasMany $relation, array $rows, string $orderColumn = 'sort_order'): void
    {
        $existing = $relation->get()->keyBy(fn (Model $model) => (int) $model->getKey());
        $keep = [];

        foreach (array_values($rows) as $position => $row) {
            $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
            unset($row['id']);
            $row[$orderColumn] = $position;

            if ($id !== null && $existing->has($id)) {
                $existing[$id]->update($row);
                $keep[] = $id;

                continue;
            }

            $keep[] = (int) $relation->create($row)->getKey();
        }

        $existing->except($keep)->each(fn (Model $model) => $model->delete());
    }
}
