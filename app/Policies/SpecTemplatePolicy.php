<?php

namespace App\Policies;

/**
 * 参数模板和分类共用权限（模块「分类与参数模板」）。
 */
class SpecTemplatePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'categories';
    }
}
