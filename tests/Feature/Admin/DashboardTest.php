<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Filament\Widgets\LowStock;
use App\Filament\Widgets\OrdersToShip;
use App\Filament\Widgets\SalesChart;
use App\Filament\Widgets\SalesOverview;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\OrderService;
use App\Support\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private OrderService $orders;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->orders = app(OrderService::class);
    }

    public function test_revenue_counts_only_paid_orders_that_were_not_refunded(): void
    {
        $paid = $this->placeTestOrder();
        $this->orders->markPaid($paid, 'fake', 'a', $paid->total, 'USD');

        $refunded = $this->placeTestOrder();
        $this->orders->markPaid($refunded, 'fake', 'b', $refunded->total, 'USD');
        $this->orders->refund($refunded);

        $this->placeTestOrder();

        $report = app(SalesReport::class);
        $this->assertSame(4500, $report->revenue(now()->subDay(), now()));
        $this->assertSame(1, $report->orderCount(now()->subDay(), now()));

        $daily = $report->dailyRevenue(30);
        $this->assertCount(30, $daily);
        $this->assertSame(4500, $daily[now()->toDateString()]);
    }

    public function test_owners_see_sales_figures(): void
    {
        $order = $this->placeTestOrder();
        $this->orders->markPaid($order, 'fake', 'a', $order->total, 'USD');
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get('/admin')->assertOk();

        Livewire::test(SalesOverview::class)
            ->assertSee('Revenue')
            ->assertSee('$45.00')
            ->assertSee('No sales in the previous 30 days');

        Livewire::test(SalesChart::class)->assertOk();
    }

    public function test_orders_to_ship_lists_paid_orders_only(): void
    {
        $paid = $this->placeTestOrder();
        $this->orders->markPaid($paid, 'fake', 'a', $paid->total, 'USD');
        $pending = $this->placeTestOrder();
        $this->actingAs(Admin::factory()->role(AdminRole::Fulfillment)->create(), 'admin');

        Livewire::test(OrdersToShip::class)
            ->assertCanSeeTableRecords([$paid])
            ->assertCanNotSeeTableRecords([$pending]);
    }

    public function test_low_stock_lists_products_and_variants_under_the_threshold(): void
    {
        $low = Product::factory()->create(['name' => 'Nearly Gone', 'quantity' => 2]);
        $plenty = Product::factory()->create(['name' => 'Plenty Left', 'quantity' => 50]);
        $variant = ProductVariant::factory()->create(['name' => 'Size XL', 'quantity' => 1]);
        $this->actingAs(Admin::factory()->role(AdminRole::Catalog)->create(), 'admin');

        Livewire::test(LowStock::class)
            ->assertCanSeeTableRecords([$low, $variant->product])
            ->assertCanNotSeeTableRecords([$plenty])
            ->assertSee('Size XL: 1');
    }

    public function test_widgets_follow_the_admin_role(): void
    {
        $this->actingAs(Admin::factory()->role(AdminRole::Catalog)->create(), 'admin');
        $this->assertFalse(SalesOverview::canView());
        $this->assertFalse(OrdersToShip::canView());
        $this->assertTrue(LowStock::canView());
        $this->get('/admin')->assertOk();

        $this->actingAs(Admin::factory()->role(AdminRole::Fulfillment)->create(), 'admin');
        $this->assertFalse(SalesOverview::canView());
        $this->assertTrue(OrdersToShip::canView());
        $this->assertFalse(LowStock::canView());
        $this->get('/admin')->assertOk();
    }
}
