<?php

namespace App\Http\Requests\Admin;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * 新增或修改角色。防止越权：只能授予自己拥有的权限；
 * 角色里原有、但自己没有的权限保持不变（既不能加，也不能去掉）。
 */
class RoleRequest extends FormRequest
{
    /**
     * 权限在校验之前检查：没有权限（或者是内置角色）时直接 403。
     */
    public function authorize(): bool
    {
        $role = $this->route('role');

        return $role instanceof Role
            ? (bool) $this->user('admin')?->can('update', $role)
            : (bool) $this->user('admin')?->can('create', Role::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Role|null $role */
        $role = $this->route('role');

        return [
            'name' => ['required', 'string', 'max:50', Rule::unique(Role::class, 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'color' => ['required', Rule::in(array_keys(Role::COLORS))],
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::enum(AdminPermission::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'permissions.required' => '请至少勾选一项权限。',
            'permissions.*.enum' => '权限 :input 不存在。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '角色名称',
            'description' => '说明',
            'color' => '标签颜色',
            'permissions' => '权限',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $denied = array_filter($this->added(), fn (string $value) => ! $this->editor()->canGrant([$value]));

            if ($denied !== []) {
                $labels = array_map(fn (string $value) => AdminPermission::from($value)->fullLabel(), $denied);
                $validator->errors()->add('permissions', '不能授予你自己没有的权限：'.implode('、', $labels).'。');
            }
        }];
    }

    /**
     * @return array{name: string, description: string|null, color: string, permissions: list<string>}
     */
    public function roleData(): array
    {
        $admin = $this->editor();
        $submitted = AdminPermission::normalize($this->submitted());

        // 自己能授予的按提交的保存；自己没有的保持角色原来的样子
        $kept = array_filter($this->existing(), fn (string $value) => ! $admin->canGrant([$value]));
        $granted = array_filter($submitted, fn (string $value) => $admin->canGrant([$value]));

        return [
            'name' => trim((string) $this->input('name')),
            'description' => filled($this->input('description')) ? trim((string) $this->input('description')) : null,
            'color' => (string) $this->input('color'),
            'permissions' => AdminPermission::normalize([...$kept, ...$granted]),
        ];
    }

    /**
     * 这次新加的权限（含自动补上的「查看」）。
     *
     * @return list<string>
     */
    private function added(): array
    {
        return array_values(array_diff(AdminPermission::normalize($this->submitted()), $this->existing()));
    }

    /**
     * @return list<string>
     */
    private function submitted(): array
    {
        return array_map('strval', (array) $this->input('permissions', []));
    }

    /**
     * @return list<string>
     */
    private function existing(): array
    {
        $role = $this->route('role');

        return $role instanceof Role ? $role->grantedPermissions() : [];
    }

    private function editor(): Admin
    {
        $admin = $this->user('admin');

        abort_unless($admin instanceof Admin, 403);

        return $admin;
    }
}
