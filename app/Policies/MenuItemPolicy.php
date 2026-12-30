<?php

namespace App\Policies;

/**
 * 导航菜单（内容管理 → 导航菜单）：查看和编辑。整个菜单一起保存，没有单独的新增 / 删除权限。
 */
class MenuItemPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'menus';
    }
}
