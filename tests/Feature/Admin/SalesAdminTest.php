<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\ShippingZones\ShippingZoneResource;
use App\Filament\Resources\TaxRates\Pages\CreateTaxRate;
use App\Filament\Resources\TaxRates\TaxRateResource;
use App\Mail\OrderShipped;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Models\TaxRate;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class SalesAdminTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->admin = Admin::factory()->create();
        $this->actingAs($this->admin, 'admin');
    }

    public function test_sales_and_shipping_pages_render(): void
    {
        $order = $this->placeTestOrder();
        $zone = ShippingZone::query()->firstOrFail();
        $rate = TaxRate::factory()->create();

        $this->get(OrderResource::getUrl('index'))->assertOk()->assertSee($order->number);
        $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertOk()->assertSee('1 Market St');
        $this->get(ShippingZoneResource::getUrl('index'))->assertOk();
        $this->get(ShippingZoneResource::getUrl('create'))->assertOk();
        $this->get(ShippingZoneResource::getUrl('edit', ['record' => $zone]))->assertOk();
        $this->get(TaxRateResource::getUrl('index'))->assertOk();
        $this->get(TaxRateResource::getUrl('edit', ['record' => $rate]))->assertOk();
    }

    public function test_admin_urls_use_the_order_id(): void
    {
        $order = $this->placeTestOrder();

        $this->assertStringEndsWith("/orders/{$order->id}", OrderResource::getUrl('view', ['record' => $order]));
    }

    public function test_order_list_filters_by_status(): void
    {
        $pending = $this->placeTestOrder();
        $paid = $this->placeTestOrder();
        app(OrderService::class)->markPaid($paid, 'fake', 'test-1', $paid->total, 'USD');

        Livewire::test(ListOrders::class)
            ->assertCanSeeTableRecords([$pending, $paid])
            ->filterTable('status', [OrderStatus::Paid->value])
            ->assertCanSeeTableRecords([$paid])
            ->assertCanNotSeeTableRecords([$pending]);
    }

    public function test_admin_can_ship_a_paid_order(): void
    {
        $order = $this->placeTestOrder();
        app(OrderService::class)->markPaid($order, 'fake', 'test-1', $order->total, 'USD');

        Livewire::test(ViewOrder::class, ['record' => $order->id])
            ->assertActionHidden('complete')
            ->callAction('ship', ['tracking_number' => '1Z999', 'tracking_url' => 'https://track.example.com/1Z999'])
            ->assertHasNoActionErrors();

        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $this->assertSame($this->admin->id, $order->history()->latest('id')->first()->admin_id);
        Mail::assertQueued(OrderShipped::class);
    }

    public function test_pending_orders_cannot_be_shipped_but_can_be_canceled(): void
    {
        $product = Product::factory()->create(['quantity' => 5]);
        $order = $this->placeTestOrder(product: $product, quantity: 2);

        Livewire::test(ViewOrder::class, ['record' => $order->id])
            ->assertActionHidden('ship')
            ->assertActionHidden('refund')
            ->callAction('cancel', ['note' => 'Duplicate order'])
            ->assertHasNoActionErrors();

        $this->assertSame(OrderStatus::Canceled, $order->fresh()->status);
        $this->assertSame(5, $product->fresh()->quantity);
    }

    public function test_tax_rates_are_unique_per_country_and_state(): void
    {
        TaxRate::factory()->create(['country_code' => 'GB', 'state' => null]);

        Livewire::test(CreateTaxRate::class)
            ->fillForm(['name' => 'VAT', 'country_code' => 'GB', 'rate' => 20, 'applies_to_shipping' => true])
            ->call('create')
            ->assertHasFormErrors(['country_code' => 'unique']);

        Livewire::test(CreateTaxRate::class)
            ->fillForm(['name' => 'Sales tax', 'country_code' => 'US', 'state' => 'CA', 'rate' => 7.25, 'applies_to_shipping' => false])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('7.250', TaxRate::query()->where('country_code', 'US')->sole()->rate);
    }
}
