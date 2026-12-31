<?php

namespace App\Policies;

use App\Models\Admin;

/**
 * 设置 → 回复模板：跟店铺设置共用权限。查看要 settings.view；设置只有查看和编辑两项，新增、修改、删除模板都要 settings.update。
 * 用模板回复客户不需要这些权限（询盘、报价单的编辑权限就够）。
 */
class ReplyTemplatePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'settings';
    }

    public function create(Admin $admin): bool
    {
        return $this->allowed($admin, 'update');
    }

    public function delete(Admin $admin): bool
    {
        return $this->allowed($admin, 'update');
    }

    public function deleteAny(Admin $admin): bool
    {
        return $this->allowed($admin, 'update');
    }
}
