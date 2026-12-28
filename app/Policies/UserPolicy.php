<?php

namespace App\Policies;

use App\Models\Admin;

/**
 * 顾客账号只读；管理员不能修改顾客资料或密码，只能发送重置密码邮件。
 */
class UserPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'customers';
    }

    public function sendPasswordReset(Admin $admin): bool
    {
        return $this->allowed($admin, 'password_reset');
    }
}
