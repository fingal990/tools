<?php

namespace App\Policies;

use App\Enums\AdminPermission;
use App\Models\Admin;

/**
 * Storefront customers, as seen from the admin panel. Customers create and
 * edit their own accounts, so admins can only look them up.
 */
class UserPolicy
{
    public function viewAny(Admin $admin): bool
    {
        return $admin->hasPermission(AdminPermission::ManageCustomers);
    }

    public function view(Admin $admin): bool
    {
        return $admin->hasPermission(AdminPermission::ManageCustomers);
    }

    public function create(Admin $admin): bool
    {
        return false;
    }

    public function update(Admin $admin): bool
    {
        return false;
    }

    public function delete(Admin $admin): bool
    {
        return false;
    }

    public function deleteAny(Admin $admin): bool
    {
        return false;
    }
}
