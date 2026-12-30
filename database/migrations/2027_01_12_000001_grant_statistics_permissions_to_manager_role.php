<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 已有站点的「运营经理」预设角色补上：查看访问统计、导出统计 CSV（新安装时 RolePreset 已经包含）。
 * 统计里的 MaxMind 密钥属于店铺设置（settings.update），不在这里。
 * 权限值写死在这里，以后改权限目录也不影响这个迁移。
 */
return new class extends Migration
{
    private const PERMISSIONS = ['statistics.view', 'statistics.export'];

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
