<?php

namespace App\Policies;

use App\Enums\AdminPermission;

class PagePolicy extends PermissionPolicy
{
    protected function permission(): AdminPermission
    {
        return AdminPermission::ManageContent;
    }
}
