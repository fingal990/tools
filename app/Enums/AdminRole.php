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
            self::Owner => '超级管理员 (Owner)',
            self::Manager => '运营经理 (Manager)',
            self::Fulfillment => '物流专员 (Fulfillment)',
            self::Catalog => '商品编辑 (Catalog)',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Owner => '拥有全部权限，包括店铺设置与管理员账号管理。',
            self::Manager => '可管理商品、订单、客户、促销、运费、内容页面与报表；不可修改店铺设置与管理员账号。',
            self::Fulfillment => '可查看订单并标记发货或完成；不可取消或退款。',
            self::Catalog => '可管理商品、分类、品牌、评价与文件管理器。',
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
