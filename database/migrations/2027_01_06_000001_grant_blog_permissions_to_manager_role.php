<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 已有站点的「运营经理」预设角色补上博客权限（新安装时 RolePreset 已经包含）。
 * 权限值写死在这里，以后改权限目录也不影响这个迁移。
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'blog_posts.view', 'blog_posts.create', 'blog_posts.update', 'blog_posts.delete',
        'blog_categories.view', 'blog_categories.create', 'blog_categories.update', 'blog_categories.delete',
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
