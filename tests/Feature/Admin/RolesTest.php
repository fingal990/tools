<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 每个后台页面对四种角色是否开放。新模块上线时把它的页面加进 pages()。
 */
class RolesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 页面 => 能打开的角色。
     *
     * @return array<string, list<RolePreset>>
     */
    private static function pages(): array
    {
        $all = RolePreset::cases();

        return [
            '/admin' => $all,
            '/admin/profile' => $all,
            '/admin/orders' => [RolePreset::Owner, RolePreset::Manager, RolePreset::Fulfillment],
            '/admin/orders/create' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/customers' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/customers/create' => [RolePreset::Owner, RolePreset::Manager],
            // 游客的往来记录：能看询盘、报价单或订单中的一种就能打开
            '/admin/customers/lookup?email=guest@example.com' => [RolePreset::Owner, RolePreset::Manager, RolePreset::Fulfillment],
            '/admin/products' => [RolePreset::Owner, RolePreset::Manager, RolePreset::Catalog],
            '/admin/products/create' => [RolePreset::Owner, RolePreset::Manager, RolePreset::Catalog],
            '/admin/categories' => [RolePreset::Owner, RolePreset::Manager, RolePreset::Catalog],
            '/admin/spec-templates' => [RolePreset::Owner, RolePreset::Manager, RolePreset::Catalog],
            '/admin/spec-templates/create' => [RolePreset::Owner, RolePreset::Manager, RolePreset::Catalog],
            '/admin/brands/create' => [RolePreset::Owner, RolePreset::Manager, RolePreset::Catalog],
            '/admin/reviews' => [RolePreset::Owner, RolePreset::Manager, RolePreset::Catalog],
            '/admin/coupons' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/pages' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/contact-messages' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/blog-posts' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/blog-posts/create' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/blog-categories' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/blog-categories/create' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/file-manager' => [RolePreset::Owner, RolePreset::Manager, RolePreset::Catalog],
            '/admin/shipping-zones' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/tax-rates' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/tax-rates/create' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/statistics' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/statistics?tab=quotes' => [RolePreset::Owner, RolePreset::Manager],
            '/admin/store-settings' => [RolePreset::Owner],
            '/admin/reply-templates' => [RolePreset::Owner],
            '/admin/reply-templates/create' => [RolePreset::Owner],
            '/admin/payments' => [RolePreset::Owner],
            '/admin/admin-accounts' => [RolePreset::Owner],
            '/admin/roles' => [RolePreset::Owner],
            '/admin/roles/create' => [RolePreset::Owner],
        ];
    }

    /**
     * @return iterable<string, array{RolePreset}>
     */
    public static function roles(): iterable
    {
        foreach (RolePreset::cases() as $role) {
            yield $role->value => [$role];
        }
    }

    #[DataProvider('roles')]
    public function test_each_role_reaches_only_its_pages(RolePreset $role): void
    {
        $this->actingAs(Admin::factory()->role($role)->create(), 'admin');

        foreach (self::pages() as $url => $allowed) {
            $response = $this->get($url);

            in_array($role, $allowed, true)
                ? $response->assertOk()
                : $response->assertForbidden();
        }
    }

    public function test_role_permissions(): void
    {
        $owner = RolePreset::Owner->role();
        $this->assertTrue($owner->is_system);
        $this->assertCount(count(AdminPermission::cases()), $owner->grantedPermissions());

        $manager = RolePreset::Manager->role();
        $this->assertFalse($manager->allows(AdminPermission::SettingsUpdate));
        $this->assertFalse($manager->allows(AdminPermission::AdminsView));
        $this->assertFalse($manager->allows(AdminPermission::RolesView));
        $this->assertTrue($manager->allows(AdminPermission::OrdersRefund));
        $this->assertTrue($manager->allows(AdminPermission::OrdersExport));
        $this->assertTrue($manager->allows(AdminPermission::ReportsView));

        $this->assertSame(['orders.view', 'orders.ship', 'orders.complete'], RolePreset::Fulfillment->role()->permissions);

        $catalog = RolePreset::Catalog->role();
        $this->assertTrue($catalog->allows(AdminPermission::ProductsDelete));
        $this->assertTrue($catalog->allows(AdminPermission::MediaUpload));
        $this->assertTrue($catalog->allows(AdminPermission::ReviewsModerate));
        $this->assertFalse($catalog->allows(AdminPermission::OrdersView));
        $this->assertFalse($catalog->allows(AdminPermission::PagesView));
    }

    public function test_inactive_admins_have_no_permissions(): void
    {
        $admin = Admin::factory()->inactive()->create();

        $this->assertFalse($admin->hasPermission(AdminPermission::ProductsView));
    }
}
