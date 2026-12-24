<?php

namespace App\Policies;

use App\Enums\AdminPermission;
use App\Models\Admin;

class AdminPolicy
{
    public function viewAny(Admin $admin): bool
    {
        return $admin->hasPermission(AdminPermission::ManageAdmins);
    }

    public function view(Admin $admin): bool
    {
        return $admin->hasPermission(AdminPermission::ManageAdmins);
    }

    public function create(Admin $admin): bool
    {
        return $admin->hasPermission(AdminPermission::ManageAdmins);
    }

    public function update(Admin $admin): bool
    {
        return $admin->hasPermission(AdminPermission::ManageAdmins);
    }

    /**
     * Owners cannot delete themselves, so at least one owner always remains.
     */
    public function delete(Admin $admin, Admin $target): bool
    {
        return $admin->hasPermission(AdminPermission::ManageAdmins) && $admin->isNot($target);
    }

    public function deleteAny(Admin $admin): bool
    {
        return false;
    }
}
