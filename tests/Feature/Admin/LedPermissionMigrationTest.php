<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * 已有站点升级后，运营经理角色自动获得报价单、询盘导出、轮播图和工程案例权限；回滚时去掉。
 */
class LedPermissionMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_08_000010_grant_led_permissions_to_manager_role.php';

    public function test_the_manager_role_gets_the_new_permissions(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $new = ['quotes.', 'banners.', 'project_cases.', 'contact_messages.export'];
        $manager = Role::query()->where('key', RolePreset::Manager->value)->sole();
        $before = array_values(array_filter($manager->permissions, fn (string $p) => ! collect($new)->contains(fn ($prefix) => str_starts_with($p, $prefix))));
        $manager->update(['permissions' => $before]);
        $catalog = Role::query()->where('key', RolePreset::Catalog->value)->sole()->permissions;

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $manager->refresh();
        foreach ([AdminPermission::QuotesView, AdminPermission::QuotesExport, AdminPermission::ContactMessagesExport, AdminPermission::BannersCreate, AdminPermission::ProjectCasesDelete] as $permission) {
            $this->assertTrue($manager->allows($permission), $permission->value);
        }
        $this->assertSame($catalog, Role::query()->where('key', RolePreset::Catalog->value)->sole()->permissions);

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        $this->assertSame($before, $manager->fresh()->permissions);
    }
}
