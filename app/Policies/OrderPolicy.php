<?php

namespace App\Policies;

use App\Enums\AdminPermission;
use App\Models\Admin;

/**
 * Orders are created by the checkout only, and never deleted.
 */
class OrderPolicy
{
    public function viewAny(Admin $admin): bool
    {
        return $admin->hasPermission(AdminPermission::ViewOrders);
    }

    public function view(Admin $admin): bool
    {
        return $admin->hasPermission(AdminPermission::ViewOrders);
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

    /**
     * Mark shipped or completed.
     */
    public function fulfill(Admin $admin): bool
    {
        return $admin->hasPermission(AdminPermission::FulfillOrders);
    }

    /**
     * Cancel or record a refund.
     */
    public function manage(Admin $admin): bool
    {
        return $admin->hasPermission(AdminPermission::ManageOrders);
    }
}
