<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 老的 admins.role 字符串转换成数据库角色。用 DatabaseMigrations：要把迁移回滚再重跑。
 */
class RoleMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_05_000000_create_admin_roles_table.php';

    public function test_old_role_strings_become_preset_roles(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $now = now();
        foreach (['owner', 'manager', 'fulfillment', 'catalog', 'mystery'] as $role) {
            DB::table('admins')->insert([
                'name' => ucfirst($role), 'email' => "{$role}@example.com", 'password' => 'x', 'is_active' => true,
                'role' => $role, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $this->assertSame(4, Role::query()->count());
        $this->assertTrue(Role::query()->where('key', 'owner')->sole()->is_system);

        $keyOf = fn (string $email) => Admin::query()->where('email', $email)->sole()->role->key;
        $this->assertSame('owner', $keyOf('owner@example.com'));
        $this->assertSame('manager', $keyOf('manager@example.com'));
        $this->assertSame('fulfillment', $keyOf('fulfillment@example.com'));
        $this->assertSame('catalog', $keyOf('catalog@example.com'));
        // 未知的值按 owner 处理（和原来的列默认值一致）
        $this->assertSame('owner', $keyOf('mystery@example.com'));

        $fulfillment = Admin::query()->where('email', 'fulfillment@example.com')->sole();
        $this->assertTrue($fulfillment->hasPermission(AdminPermission::OrdersShip));
        $this->assertFalse($fulfillment->hasPermission(AdminPermission::OrdersCancel));
    }

    public function test_presets_match_their_descriptions(): void
    {
        foreach (RolePreset::cases() as $preset) {
            $role = Role::query()->where('key', $preset->value)->sole();
            $this->assertSame($preset->label(), $role->name);
            $this->assertSame($preset === RolePreset::Owner ? [] : $preset->permissions(), $role->permissions);
        }
    }
}
