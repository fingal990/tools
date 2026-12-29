<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\AdminRole;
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
     * @return array<string, list<AdminRole>>
     */
    private static function pages(): array
    {
        $all = AdminRole::cases();

        return [
            '/admin' => $all,
            '/admin/profile' => $all,
            '/admin/orders' => [AdminRole::Owner, AdminRole::Manager, AdminRole::Fulfillment],
            '/admin/customers' => [AdminRole::Owner, AdminRole::Manager],
            '/admin/products' => [AdminRole::Owner, AdminRole::Manager, AdminRole::Catalog],
            '/admin/products/create' => [AdminRole::Owner, AdminRole::Manager, AdminRole::Catalog],
            '/admin/categories' => [AdminRole::Owner, AdminRole::Manager, AdminRole::Catalog],
            '/admin/brands/create' => [AdminRole::Owner, AdminRole::Manager, AdminRole::Catalog],
            '/admin/reviews' => [AdminRole::Owner, AdminRole::Manager, AdminRole::Catalog],
            '/admin/coupons' => [AdminRole::Owner, AdminRole::Manager],
            '/admin/pages' => [AdminRole::Owner, AdminRole::Manager],
            '/admin/file-manager' => [AdminRole::Owner, AdminRole::Manager, AdminRole::Catalog],
            '/admin/shipping-zones' => [AdminRole::Owner, AdminRole::Manager],
            '/admin/tax-rates' => [AdminRole::Owner, AdminRole::Manager],
            '/admin/tax-rates/create' => [AdminRole::Owner, AdminRole::Manager],
            '/admin/store-settings' => [AdminRole::Owner],
            '/admin/admin-accounts' => [AdminRole::Owner],
        ];
    }

    /**
     * @return iterable<string, array{AdminRole}>
     */
    public static function roles(): iterable
    {
        foreach (AdminRole::cases() as $role) {
            yield $role->value => [$role];
        }
    }

    #[DataProvider('roles')]
    public function test_each_role_reaches_only_its_pages(AdminRole $role): void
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
        $this->assertCount(count(AdminPermission::cases()), AdminRole::Owner->permissions());
        $this->assertFalse(AdminRole::Manager->allows(AdminPermission::ManageSettings));
        $this->assertFalse(AdminRole::Manager->allows(AdminPermission::ManageAdmins));
        $this->assertTrue(AdminRole::Manager->allows(AdminPermission::ManageOrders));
        $this->assertSame([AdminPermission::ViewOrders, AdminPermission::FulfillOrders], AdminRole::Fulfillment->permissions());
        $this->assertSame([AdminPermission::ManageCatalog, AdminPermission::ManageMedia], AdminRole::Catalog->permissions());
    }

    public function test_inactive_admins_have_no_permissions(): void
    {
        $admin = Admin::factory()->inactive()->create();

        $this->assertFalse($admin->hasPermission(AdminPermission::ManageCatalog));
    }
}
