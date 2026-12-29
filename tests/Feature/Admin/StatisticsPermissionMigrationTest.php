<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * 已有站点升级后，运营经理自动可以查看和导出访问统计；物流专员和商品编辑不受影响；回滚时去掉。
 */
class StatisticsPermissionMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_12_000001_grant_statistics_permissions_to_manager_role.php';

    private const NEW = ['statistics.view', 'statistics.export'];

    public function test_the_manager_role_gets_the_statistics_permissions(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $manager = Role::query()->where('key', RolePreset::Manager->value)->sole();
        $before = array_values(array_diff($manager->permissions, self::NEW));
        $manager->update(['permissions' => $before]);
        $catalog = Role::query()->where('key', RolePreset::Catalog->value)->sole()->permissions;

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $manager->refresh();
        $this->assertTrue($manager->allows(AdminPermission::StatisticsView));
        $this->assertTrue($manager->allows(AdminPermission::StatisticsExport));
        $this->assertFalse($manager->allows(AdminPermission::SettingsUpdate));
        $this->assertSame($catalog, Role::query()->where('key', RolePreset::Catalog->value)->sole()->permissions);

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        $this->assertSame($before, $manager->fresh()->permissions);
    }
}
