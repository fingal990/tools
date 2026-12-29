<?php

namespace Tests\Feature\Blog;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * 已有站点升级后，运营经理角色自动获得博客权限；回滚时去掉。
 */
class BlogPermissionMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_06_000001_grant_blog_permissions_to_manager_role.php';

    public function test_the_manager_role_gets_blog_permissions(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        // 模拟升级前的运营经理：没有博客权限，另有一项自定义改动（去掉了退款）
        $manager = Role::query()->where('key', RolePreset::Manager->value)->sole();
        $before = array_values(array_filter(
            $manager->permissions,
            fn (string $p) => ! str_starts_with($p, 'blog_') && $p !== 'orders.refund',
        ));
        $manager->update(['permissions' => $before]);
        $catalog = Role::query()->where('key', RolePreset::Catalog->value)->sole()->permissions;

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $manager->refresh();
        $this->assertTrue($manager->allows(AdminPermission::BlogPostsCreate));
        $this->assertTrue($manager->allows(AdminPermission::BlogCategoriesDelete));
        $this->assertFalse($manager->allows(AdminPermission::OrdersRefund), '其他自定义设置保持不变');
        $this->assertSame($catalog, Role::query()->where('key', RolePreset::Catalog->value)->sole()->permissions);

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        $this->assertSame($before, $manager->fresh()->permissions);
    }
}
