<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class DashboardPageTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_owners_see_sales_figures(): void
    {
        $order = $this->placeTestOrder();
        app(OrderService::class)->markPaid($order, 'fake', 'a', $order->total, 'USD');
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get('/admin')
            ->assertOk()
            ->assertSee('营业额')
            ->assertSee('$45.00')
            ->assertSee('前 30 天暂无销售数据')
            ->assertSee('adminLineChart')
            ->assertSee('有 1 笔已付款订单等待发货')
            ->assertSee('#'.$order->number);
    }

    public function test_orders_to_ship_lists_paid_orders_only(): void
    {
        $paid = $this->placeTestOrder();
        app(OrderService::class)->markPaid($paid, 'fake', 'a', $paid->total, 'USD');
        $pending = $this->placeTestOrder();
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');

        $this->get('/admin')
            ->assertSee('#'.$paid->number)
            ->assertDontSee('#'.$pending->number);
    }

    public function test_low_stock_lists_products_and_variants_under_the_threshold(): void
    {
        Product::factory()->create(['name' => 'Nearly Gone', 'quantity' => 2]);
        Product::factory()->create(['name' => 'Plenty Left', 'quantity' => 50]);
        ProductVariant::factory()->create(['name' => 'Size XL', 'quantity' => 1]);
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');

        $this->get('/admin')
            ->assertSee('低库存商品')
            ->assertSee('Nearly Gone')
            ->assertSee('Size XL: 1')
            ->assertDontSee('Plenty Left')
            ->assertSee('商品资料健康度');
    }

    public function test_sections_follow_the_admin_role(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get('/admin')
            ->assertOk()
            ->assertDontSee('营业额')
            ->assertDontSee('待发货订单')
            ->assertSee('低库存商品');

        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');
        $this->get('/admin')
            ->assertOk()
            ->assertDontSee('营业额')
            ->assertSee('待发货订单')
            ->assertDontSee('低库存商品');
    }
}
