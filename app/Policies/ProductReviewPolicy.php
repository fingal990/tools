<?php

namespace App\Policies;

use App\Models\Admin;

/**
 * 管理员审核评价，但不能代写或修改评价内容。
 */
class ProductReviewPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'reviews';
    }

    /**
     * 通过或拒绝。
     */
    public function moderate(Admin $admin): bool
    {
        return $this->allowed($admin, 'moderate');
    }
}
