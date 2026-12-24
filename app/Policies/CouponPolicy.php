<?php

namespace App\Policies;

use App\Enums\AdminPermission;

class CouponPolicy extends PermissionPolicy
{
    protected function permission(): AdminPermission
    {
        return AdminPermission::ManagePromotions;
    }
}
