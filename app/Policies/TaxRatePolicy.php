<?php

namespace App\Policies;

use App\Enums\AdminPermission;

class TaxRatePolicy extends PermissionPolicy
{
    protected function permission(): AdminPermission
    {
        return AdminPermission::ManageShipping;
    }
}
