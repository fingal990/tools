<?php

namespace App\Policies;

use App\Enums\AdminPermission;

class CategoryPolicy extends PermissionPolicy
{
    protected function permission(): AdminPermission
    {
        return AdminPermission::ManageCatalog;
    }
}
