<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum AdminRole: string implements HasColor, HasDescription, HasLabel
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Fulfillment = 'fulfillment';
    case Catalog = 'catalog';

    public function getLabel(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::Fulfillment => 'Fulfillment',
            self::Catalog => 'Catalog editor',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Owner => 'Everything, including store settings and admin accounts.',
            self::Manager => 'Products, orders, customers, promotions, shipping, content pages and reports. No settings or admin accounts.',
            self::Fulfillment => 'Sees orders and marks them shipped or completed. Cannot cancel or refund.',
            self::Catalog => 'Products, categories, brands, reviews and the file manager.',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Owner => 'danger',
            self::Manager => 'warning',
            self::Fulfillment, self::Catalog => 'gray',
        };
    }

    /**
     * @return list<AdminPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => AdminPermission::cases(),
            self::Manager => array_values(array_filter(
                AdminPermission::cases(),
                fn (AdminPermission $permission) => ! in_array($permission, [AdminPermission::ManageSettings, AdminPermission::ManageAdmins], true),
            )),
            self::Fulfillment => [AdminPermission::ViewOrders, AdminPermission::FulfillOrders],
            self::Catalog => [AdminPermission::ManageCatalog, AdminPermission::ManageMedia],
        };
    }

    public function allows(AdminPermission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }
}
