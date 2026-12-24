<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Filament\Pages\StoreSettingsPage;
use App\Mail\NewOrderAlert;
use App\Models\Admin;
use App\Services\OrderService;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class StoreSettingsTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    public function test_owners_can_change_the_store_details(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        Livewire::test(StoreSettingsPage::class)
            ->fillForm([
                'store_name' => 'Northwind Goods',
                'contact_email' => 'hello@northwind.example',
                'phone' => '+1 555 0100',
                'address' => "1 Main St\nPortland, OR",
                'low_stock_threshold' => 3,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Northwind Goods', config('app.name'));
        $this->assertSame(3, app(StoreSettings::class)->lowStockThreshold());

        // A fresh instance reads the saved values back from the database.
        Cache::flush();
        $this->assertSame('+1 555 0100', (new StoreSettings)->get('phone'));

        $this->get('/')
            ->assertOk()
            ->assertSee('Northwind Goods')
            ->assertSee('hello@northwind.example')
            ->assertSee('+1 555 0100');
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        Livewire::test(StoreSettingsPage::class)
            ->fillForm(['contact_email' => 'not-an-email', 'low_stock_threshold' => -1])
            ->call('save')
            ->assertHasFormErrors(['contact_email', 'low_stock_threshold']);
    }

    public function test_new_order_alerts_go_to_the_configured_address(): void
    {
        Mail::fake();
        app(StoreSettings::class)->save(['order_notification_email' => 'orders@northwind.example']);

        $order = $this->placeTestOrder();
        app(OrderService::class)->markPaid($order, 'fake', 'test-1', $order->total, 'USD');

        Mail::assertQueued(NewOrderAlert::class, fn ($mail) => $mail->hasTo('orders@northwind.example'));
    }

    public function test_only_owners_can_open_settings(): void
    {
        $this->actingAs(Admin::factory()->role(AdminRole::Manager)->create(), 'admin');

        $this->get(StoreSettingsPage::getUrl())->assertForbidden();
    }
}
