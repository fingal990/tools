<?php

namespace App\Policies;

use App\Enums\AdminPermission;
use App\Models\Admin;

/**
 * Admins moderate reviews; they cannot write them.
 */
class ProductReviewPolicy extends PermissionPolicy
{
    protected function permission(): AdminPermission
    {
        return AdminPermission::ManageCatalog;
    }

    public function create(Admin $admin): bool
    {
        return false;
    }

    public function update(Admin $admin): bool
    {
        return false;
    }

    /**
     * Approve or reject.
     */
    public function moderate(Admin $admin): bool
    {
        return $admin->hasPermission($this->permission());
    }
}
