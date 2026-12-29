<?php

namespace App\Policies;

use App\Models\Admin;

/**
 * 客户留言：查看、标记已处理（update）、删除。留言只由前台联系表单创建。
 */
class ContactMessagePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'contact_messages';
    }

    public function export(Admin $admin): bool
    {
        return $this->allowed($admin, 'export');
    }
}
