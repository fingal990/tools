<?php

namespace App\Policies;

use App\Enums\AdminPermission;

class BrandPolicy extends PermissionPolicy
{
    protected function permission(): AdminPermission
    {
        return AdminPermission::ManageCatalog;
    }
}
