<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * 已有站点升级后，运营经理自动获得确认收款、添加和编辑客户的权限，但没有支付方式设置；回滚时去掉。
 */
class PaymentCustomerPermissionMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_11_000002_grant_payment_and_customer_permissions_to_manager_role.php';

    private const NEW = ['orders.confirm_payment', 'customers.create', 'customers.update'];

    public function test_the_manager_role_gets_the_new_permissions(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $manager = Role::query()->where('key', RolePreset::Manager->value)->sole();
        $before = array_values(array_diff($manager->permissions, self::NEW));
        $manager->update(['permissions' => $before]);
        $catalog = Role::query()->where('key', RolePreset::Catalog->value)->sole()->permissions;

        Artisan::call('migrate', ['--path' => self::MIGRATION]);
        $manager->refresh();

        $this->assertTrue($manager->allows(AdminPermission::OrdersConfirmPayment));
        $this->assertTrue($manager->allows(AdminPermission::CustomersCreate));
        $this->assertTrue($manager->allows(AdminPermission::CustomersUpdate));
        $this->assertFalse($manager->allows(AdminPermission::PaymentsView));
        $this->assertSame($catalog, Role::query()->where('key', RolePreset::Catalog->value)->sole()->permissions);

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        $this->assertSame($before, $manager->fresh()->permissions);
    }
}
