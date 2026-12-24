<?php

namespace App\Policies;

use App\Enums\AdminPermission;
use App\Models\Admin;

/**
 * Admin panel policy where one permission covers every action on a model.
 * Policies only run for admins; the storefront does not use them.
 */
abstract class PermissionPolicy
{
    abstract protected function permission(): AdminPermission;

    public function viewAny(Admin $admin): bool
    {
        return $admin->hasPermission($this->permission());
    }

    public function view(Admin $admin): bool
    {
        return $admin->hasPermission($this->permission());
    }

    public function create(Admin $admin): bool
    {
        return $admin->hasPermission($this->permission());
    }

    public function update(Admin $admin): bool
    {
        return $admin->hasPermission($this->permission());
    }

    public function delete(Admin $admin): bool
    {
        return $admin->hasPermission($this->permission());
    }

    public function deleteAny(Admin $admin): bool
    {
        return $admin->hasPermission($this->permission());
    }
}
