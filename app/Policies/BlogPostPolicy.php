<?php

namespace App\Policies;

/**
 * 博客文章：查看 / 新增 / 编辑 / 删除。
 */
class BlogPostPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'blog_posts';
    }
}
