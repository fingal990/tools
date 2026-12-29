<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 已有站点的「运营经理」预设角色补上报价单、询盘导出、首页轮播图和工程案例权限
 * （新安装时 RolePreset 已经包含）。权限值写死在这里，以后改权限目录也不影响这个迁移。
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'quotes.view', 'quotes.update', 'quotes.delete', 'quotes.export',
        'contact_messages.export',
        'banners.view', 'banners.create', 'banners.update', 'banners.delete',
        'project_cases.view', 'project_cases.create', 'project_cases.update', 'project_cases.delete',
    ];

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
