<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * 已有站点升级后，运营经理自动获得「后台开单」，其他角色不变；回滚时去掉。
 */
class CreateOrderPermissionMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_20_000001_grant_create_order_permission_to_manager_role.php';

    public function test_the_manager_role_gets_the_new_permission(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $manager = Role::query()->where('key', RolePreset::Manager->value)->sole();
        $before = array_values(array_diff($manager->permissions, ['orders.create']));
        $manager->update(['permissions' => $before]);
        $fulfillment = Role::query()->where('key', RolePreset::Fulfillment->value)->sole()->permissions;

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $manager->refresh();
        $this->assertTrue($manager->allows(AdminPermission::OrdersCreate));
        $this->assertSame($fulfillment, Role::query()->where('key', RolePreset::Fulfillment->value)->sole()->permissions);

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $this->assertSame($before, $manager->fresh()->permissions);
    }
}
