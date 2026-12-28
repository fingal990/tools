<?php

namespace App\Policies;

use App\Models\Admin;

/**
 * 管理员账号。不能删除自己，也不能重置自己的两步验证（自己的在个人资料里管理）。
 */
class AdminPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'admins';
    }

    public function delete(Admin $admin, ?Admin $target = null): bool
    {
        return $this->allowed($admin, 'delete') && ($target === null || $admin->isNot($target));
    }

    public function deleteAny(Admin $admin): bool
    {
        return false;
    }

    public function resetTwoFactor(Admin $admin, Admin $target): bool
    {
        return $this->allowed($admin, 'reset_2fa') && $admin->isNot($target);
    }
}
