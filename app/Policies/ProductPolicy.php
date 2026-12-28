<?php

namespace App\Policies;

use App\Models\Admin;

class ProductPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'products';
    }

    /**
     * CSV 导入（会新建和更新商品）。
     */
    public function import(Admin $admin): bool
    {
        return $this->allowed($admin, 'import');
    }

    public function export(Admin $admin): bool
    {
        return $this->allowed($admin, 'export');
    }
}
