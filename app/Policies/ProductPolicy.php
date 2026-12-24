<?php

namespace App\Policies;

use App\Enums\AdminPermission;

class ProductPolicy extends PermissionPolicy
{
    protected function permission(): AdminPermission
    {
        return AdminPermission::ManageCatalog;
    }
}
