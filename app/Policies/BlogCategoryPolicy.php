<?php

namespace App\Policies;

/**
 * 博客分类：查看 / 新增 / 编辑 / 删除。
 */
class BlogCategoryPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'blog_categories';
    }
}
