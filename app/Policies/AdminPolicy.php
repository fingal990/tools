<?php

namespace App\Policies;

use App\Models\Admin;

/**
 * 管理员账号。不能删除自己，也不能重置自己的两步验证（自己的在个人资料里管理）。
 * 防止越权：只能修改、删除自己能分配其角色的账号（例如非超级管理员不能改超级管理员的密码）。
 */
class AdminPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'admins';
    }

    public function update(Admin $admin, ?Admin $target = null): bool
    {
        return $this->allowed($admin, 'update') && ($target === null || $admin->is($target) || $this->manages($admin, $target));
    }

    public function delete(Admin $admin, ?Admin $target = null): bool
    {
        return $this->allowed($admin, 'delete') && ($target === null || ($admin->isNot($target) && $this->manages($admin, $target)));
    }

    public function deleteAny(Admin $admin): bool
    {
        return false;
    }

    public function resetTwoFactor(Admin $admin, Admin $target): bool
    {
        return $this->allowed($admin, 'reset_2fa') && $admin->isNot($target) && $this->manages($admin, $target);
    }

    private function manages(Admin $admin, Admin $target): bool
    {
        return $target->role === null || $admin->canAssignRole($target->role);
    }
}
