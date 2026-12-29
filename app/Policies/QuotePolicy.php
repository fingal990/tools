<?php

namespace App\Policies;

use App\Models\Admin;

/**
 * 报价单：只由前台报价器生成；后台查看、改状态和备注、删除、导出。
 */
class QuotePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'quotes';
    }

    public function export(Admin $admin): bool
    {
        return $this->allowed($admin, 'export');
    }
}
