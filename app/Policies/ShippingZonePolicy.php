<?php

namespace App\Policies;

use App\Enums\AdminPermission;

class ShippingZonePolicy extends PermissionPolicy
{
    protected function permission(): AdminPermission
    {
        return AdminPermission::ManageShipping;
    }
}
