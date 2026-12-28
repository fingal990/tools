<?php

namespace App\Policies;

class ShippingZonePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'shipping_zones';
    }
}
