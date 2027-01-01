<?php

namespace App\Enums;

use App\Models\Role;

/**
 * 预设角色。只用来导入 admin_roles 表和在测试里快速取角色；
 * 实际权限以数据库里的角色为准，Owner 可以在后台修改除 Owner 以外的角色。
 */
enum RolePreset: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Fulfillment = 'fulfillment';
    case Catalog = 'catalog';

    public function label(): string
    {
        return match ($this) {
            self::Owner => '超级管理员',
            self::Manager => '运营经理',
            self::Fulfillment => '物流专员',
            self::Catalog => '商品编辑',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => '拥有全部权限，包括店铺设置、支付方式、管理员账号和角色管理。内置角色，不能修改或删除。',
            self::Manager => '可管理商品、订单（含后台开单、登记和确认银行转账收款）、报价单与询盘、顾客（含添加和停用）、促销、运费、轮播图、工程案例、导航菜单、内容页面，查看销售报表和访问统计；不能修改店铺设置、支付方式、管理员账号和角色。',
            self::Fulfillment => '可查看订单并标记发货或完成；不能取消或退款。',
            self::Catalog => '可管理商品、分类、品牌、评价和文件管理器。',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Owner => 'danger',
            self::Manager => 'warning',
            self::Fulfillment => 'info',
            self::Catalog => 'primary',
        };
    }

    /**
     * Owner 的权限不看这里（内置角色总是拥有全部权限），列出来只为显示。
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => array_map(fn (AdminPermission $p) => $p->value, AdminPermission::cases()),
            self::Manager => array_values(array_diff(
                array_map(fn (AdminPermission $p) => $p->value, AdminPermission::cases()),
                AdminPermission::valuesOfModules(['settings', 'payments', 'admins', 'roles']),
            )),
            self::Fulfillment => [AdminPermission::OrdersView->value, AdminPermission::OrdersShip->value, AdminPermission::OrdersComplete->value],
            self::Catalog => AdminPermission::valuesOfModules(['products', 'categories', 'brands', 'reviews', 'media']),
        };
    }

    /**
     * 写进 admin_roles 的字段。
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'key' => $this->value,
            'name' => $this->label(),
            'description' => $this->description(),
            'color' => $this->color(),
            'is_system' => $this === self::Owner,
            'permissions' => $this === self::Owner ? [] : $this->permissions(),
        ];
    }

    /**
     * 数据库里的预设角色，不存在时创建（测试和全新安装用）。
     */
    public function role(): Role
    {
        return Role::query()->firstOrCreate(['key' => $this->value], $this->attributes());
    }
}
