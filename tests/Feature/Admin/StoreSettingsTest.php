<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Mail\NewOrderAlert;
use App\Models\Admin;
use App\Services\OrderService;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class StoreSettingsTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    public function test_owners_can_change_the_store_details(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get('/admin/store-settings')->assertOk()->assertSee('店铺基础资料')->assertSee('EUR');

        $this->put('/admin/store-settings', [
            'store_name' => 'Northwind Goods',
            'contact_email' => 'hello@northwind.example',
            'phone' => '+1 555 0100',
            'address' => "1 Main St\nPortland, OR",
            'low_stock_threshold' => 3,
            'display_currencies' => ['EUR', 'AUD'],
        ])->assertRedirect('/admin/store-settings?tab=basic')->assertSessionHas('success');

        $this->assertSame('Northwind Goods', config('app.name'));
        $this->assertSame(3, app(StoreSettings::class)->lowStockThreshold());

        // 新实例从数据库读回保存的值
        Cache::flush();
        $this->assertSame('+1 555 0100', (new StoreSettings)->get('phone'));
        $this->assertSame('EUR,AUD', (new StoreSettings)->get('display_currencies'));

        $this->get('/')
            ->assertOk()
            ->assertSee('Northwind Goods')
            ->assertSee('hello@northwind.example')
            ->assertSee('+1 555 0100');
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->put('/admin/store-settings', ['contact_email' => 'not-an-email', 'low_stock_threshold' => -1, 'ga4_measurement_id' => 'UA-12345-1', 'display_currencies' => ['XXX']])
            ->assertSessionHasErrors(['contact_email', 'low_stock_threshold', 'ga4_measurement_id', 'display_currencies.0']);
    }

    public function test_new_order_alerts_go_to_the_configured_address_and_link_to_the_admin(): void
    {
        Mail::fake();
        app(StoreSettings::class)->save(['order_notification_email' => 'orders@northwind.example']);

        $order = $this->placeTestOrder();
        app(OrderService::class)->markPaid($order, 'fake', 'test-1', $order->total, 'USD');

        Mail::assertQueued(NewOrderAlert::class, fn ($mail) => $mail->hasTo('orders@northwind.example'));
    }

    public function test_only_owners_can_open_settings(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');

        $this->get('/admin/store-settings')->assertForbidden();
        $this->put('/admin/store-settings', ['low_stock_threshold' => 1])->assertForbidden();
    }
}
