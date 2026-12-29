<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 列表里的开关（components/admin/toggle.blade.php）：只允许修改白名单里的布尔字段。
 */
trait TogglesFields
{
    /**
     * @param  list<string>  $fields
     */
    protected function toggleField(Request $request, Model $model, array $fields): JsonResponse
    {
        $data = $request->validate([
            'field' => ['required', 'string', Rule::in($fields)],
            'value' => ['required', 'boolean'],
        ]);

        $model->update([$data['field'] => (bool) $data['value']]);

        return response()->json([
            'field' => $data['field'],
            'value' => (bool) $model->fresh()->getAttribute($data['field']),
            'message' => '已保存。',
        ]);
    }
}
