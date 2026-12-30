<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 已有站点的「运营经理」预设角色补上：确认银行转账收款、添加客户、编辑和停用客户
 * （新安装时 RolePreset 已经包含）。支付方式（payments.*）和店铺设置一样只给超级管理员，不在这里。
 * 权限值写死在这里，以后改权限目录也不影响这个迁移。
 */
return new class extends Migration
{
    private const PERMISSIONS = ['orders.confirm_payment', 'customers.create', 'customers.update'];

    public function up(): void
    {
        $this->change(fn (array $permissions) => array_values(array_unique([...$permissions, ...self::PERMISSIONS])));
    }

    public function down(): void
    {
        $this->change(fn (array $permissions) => array_values(array_diff($permissions, self::PERMISSIONS)));
    }

    /**
     * @param  callable(list<string>): list<string>  $change
     */
    private function change(callable $change): void
    {
        $role = DB::table('admin_roles')->where('key', 'manager')->where('is_system', false)->first();

        if ($role === null) {
            return;
        }

        $permissions = json_decode((string) $role->permissions, true);

        DB::table('admin_roles')->where('id', $role->id)->update([
            'permissions' => json_encode($change(is_array($permissions) ? $permissions : [])),
            'updated_at' => now(),
        ]);
    }
};
