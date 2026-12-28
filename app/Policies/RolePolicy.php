<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Role;

/**
 * 角色与权限。内置的超级管理员角色不能修改或删除。
 */
class RolePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'roles';
    }

    public function update(Admin $admin, ?Role $role = null): bool
    {
        return $this->allowed($admin, 'update') && ! $role?->is_system;
    }

    public function delete(Admin $admin, ?Role $role = null): bool
    {
        return $this->allowed($admin, 'delete') && ! $role?->is_system;
    }
}
