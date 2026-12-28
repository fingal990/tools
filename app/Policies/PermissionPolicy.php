<?php

namespace App\Policies;

use App\Enums\AdminPermission;
use App\Models\Admin;

/**
 * 后台策略基类：按「模块.动作」检查权限。viewAny/view → view，create → create，
 * update（含列表开关）→ update，delete/deleteAny（含批量删除）→ delete。
 * 模块没有某个动作（例如订单没有 create）时一律拒绝。
 */
abstract class PermissionPolicy
{
    abstract protected function module(): string;

    protected function allowed(Admin $admin, string $action): bool
    {
        $permission = AdminPermission::for($this->module(), $action);

        return $permission !== null && $admin->hasPermission($permission);
    }

    public function viewAny(Admin $admin): bool
    {
        return $this->allowed($admin, 'view');
    }

    public function view(Admin $admin): bool
    {
        return $this->allowed($admin, 'view');
    }

    public function create(Admin $admin): bool
    {
        return $this->allowed($admin, 'create');
    }

    public function update(Admin $admin): bool
    {
        return $this->allowed($admin, 'update');
    }

    public function delete(Admin $admin): bool
    {
        return $this->allowed($admin, 'delete');
    }

    public function deleteAny(Admin $admin): bool
    {
        return $this->allowed($admin, 'delete');
    }
}
