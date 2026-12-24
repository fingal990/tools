<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\AdminRole;
use App\Filament\Pages\StoreSettingsPage;
use App\Filament\Resources\Admins\AdminResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\ShippingZones\ShippingZoneResource;
use App\Filament\Resources\TaxRates\TaxRateResource;
use App\Models\Admin;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function pages(): array
    {
        return [
            'products' => ProductResource::getUrl('index'),
            'categories' => CategoryResource::getUrl('index'),
            'orders' => OrderResource::getUrl('index'),
            'customers' => CustomerResource::getUrl('index'),
            'shipping' => ShippingZoneResource::getUrl('index'),
            'taxes' => TaxRateResource::getUrl('index'),
            'admins' => AdminResource::getUrl('index'),
            'settings' => StoreSettingsPage::getUrl(),
        ];
    }

    /**
     * @param  list<string>  $allowed
     */
    private function assertAccess(AdminRole $role, array $allowed): void
    {
        $this->actingAs(Admin::factory()->role($role)->create(), 'admin');

        $this->get('/admin')->assertOk();

        foreach ($this->pages() as $name => $url) {
            $expected = in_array($name, $allowed, true) ? 200 : 403;
            $this->assertSame($expected, $this->get($url)->status(), "{$role->value} → {$name}");
        }
    }

    public function test_owners_can_open_everything(): void
    {
        $this->assertAccess(AdminRole::Owner, array_keys($this->pages()));
    }

    public function test_managers_cannot_open_settings_or_admin_accounts(): void
    {
        $this->assertAccess(AdminRole::Manager, ['products', 'categories', 'orders', 'customers', 'shipping', 'taxes']);
    }

    public function test_fulfillment_staff_only_see_orders(): void
    {
        $this->assertAccess(AdminRole::Fulfillment, ['orders']);
    }

    public function test_catalog_editors_only_see_the_catalog(): void
    {
        $this->assertAccess(AdminRole::Catalog, ['products', 'categories']);
    }

    public function test_fulfillment_staff_can_ship_but_not_cancel_or_refund(): void
    {
        Mail::fake();
        $order = $this->placeTestOrder();
        app(OrderService::class)->markPaid($order, 'fake', 'test-1', $order->total, 'USD');

        $this->actingAs(Admin::factory()->role(AdminRole::Fulfillment)->create(), 'admin');

        Livewire::test(ViewOrder::class, ['record' => $order->id])
            ->assertActionVisible('ship')
            ->assertActionHidden('cancel')
            ->assertActionHidden('refund');

        $this->actingAs(Admin::factory()->role(AdminRole::Manager)->create(), 'admin');

        Livewire::test(ViewOrder::class, ['record' => $order->id])
            ->assertActionVisible('ship')
            ->assertActionVisible('cancel')
            ->assertActionVisible('refund');
    }

    public function test_role_permissions(): void
    {
        $this->assertCount(count(AdminPermission::cases()), AdminRole::Owner->permissions());
        $this->assertFalse(AdminRole::Manager->allows(AdminPermission::ManageAdmins));
        $this->assertFalse(Admin::factory()->inactive()->make()->hasPermission(AdminPermission::ViewOrders));
    }
}
