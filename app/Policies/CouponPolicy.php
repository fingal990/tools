<?php

namespace App\Policies;

class CouponPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'coupons';
    }
}
