<?php

namespace Tests\Feature\Pages;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * 已有站点升级后，运营经理角色自动获得客户留言权限；回滚时去掉。
 */
class ContactMessagePermissionMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_07_000002_grant_contact_message_permissions_to_manager_role.php';

    public function test_the_manager_role_gets_contact_message_permissions(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $manager = Role::query()->where('key', RolePreset::Manager->value)->sole();
        $before = array_values(array_filter($manager->permissions, fn (string $p) => ! str_starts_with($p, 'contact_messages.')));
        $manager->update(['permissions' => $before]);
        $catalog = Role::query()->where('key', RolePreset::Catalog->value)->sole()->permissions;

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $manager->refresh();
        $this->assertTrue($manager->allows(AdminPermission::ContactMessagesView));
        $this->assertTrue($manager->allows(AdminPermission::ContactMessagesUpdate));
        $this->assertTrue($manager->allows(AdminPermission::ContactMessagesDelete));
        $this->assertSame($catalog, Role::query()->where('key', RolePreset::Catalog->value)->sole()->permissions);

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        $this->assertSame($before, $manager->fresh()->permissions);
    }
}
