<?php

namespace App\Policies;

/**
 * 首页轮播图：增删改查。
 */
class BannerPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'banners';
    }
}
