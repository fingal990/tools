<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\RolePreset;
use App\Mail\OrderShipped;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class OrderAdminTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->admin = Admin::factory()->create(['name' => 'Olive Owner']);
        $this->actingAs($this->admin, 'admin');
    }

    private function paidOrder(?Product $product = null): Order
    {
        $order = $this->placeTestOrder(product: $product);
        app(OrderService::class)->markPaid($order, 'fake', 'ref-'.$order->id, $order->total, 'USD');

        return $order->fresh();
    }

    public function test_the_order_page_shows_the_details(): void
    {
        $order = $this->paidOrder();

        $this->get("/admin/orders/{$order->id}")
            ->assertOk()
            ->assertSee('#'.$order->number)
            ->assertSee('1 Market St')
            ->assertSee('guest@example.com')
            ->assertSee('$45.00')
            ->assertSee('已付款')
            ->assertSee('访客下单')
            ->assertSee('标记为已发货')
            ->assertSee('取消订单');
    }

    public function test_the_list_has_status_tabs_search_and_filters(): void
    {
        $pending = $this->placeTestOrder();
        $paid = $this->paidOrder();

        $this->get('/admin/orders')
            ->assertOk()
            ->assertSee($pending->number)
            ->assertSee($paid->number)
            ->assertSeeInOrder(['待付款', '1', '待发货', '1']);

        $this->get('/admin/orders?tab=paid')->assertSee($paid->number)->assertDontSee($pending->number);
        $this->get('/admin/orders?status[]=pending')->assertSee($pending->number)->assertDontSee($paid->number);
        $this->get('/admin/orders?q=%23'.$paid->number)->assertSee($paid->number)->assertDontSee($pending->number);
        $this->get('/admin/orders?sort=total&dir=asc')->assertOk();
    }

    public function test_the_sidebar_counts_orders_waiting_to_ship(): void
    {
        $this->paidOrder();
        $this->paidOrder();

        $this->get('/admin')->assertSeeInOrder(['订单管理', '2']);
    }

    public function test_admin_urls_use_the_order_id(): void
    {
        $order = $this->placeTestOrder();

        $this->assertStringEndsWith("/admin/orders/{$order->id}", route('admin.orders.show', $order));
        $this->get("/admin/orders/{$order->token}")->assertNotFound();
    }

    public function test_admins_can_ship_a_paid_order(): void
    {
        $order = $this->paidOrder();

        $this->post("/admin/orders/{$order->id}/ship", ['tracking_number' => '1Z999', 'tracking_url' => 'not a url'])
            ->assertSessionHasErrorsIn('ship', 'tracking_url');

        $this->post("/admin/orders/{$order->id}/ship", ['tracking_number' => '1Z999', 'tracking_url' => 'https://track.example.com/1Z999'])
            ->assertRedirect("/admin/orders/{$order->id}")
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $this->assertSame('1Z999', $order->tracking_number);
        $this->assertSame($this->admin->id, $order->history->last()->admin_id);
        // Shipped from the Chinese admin, the customer's mail stays English
        Mail::assertQueued(OrderShipped::class, function (OrderShipped $mail): bool {
            $html = $mail->render();

            return str_contains($html, 'All rights reserved.') && ! str_contains($html, '保留所有权利');
        });

        $this->get("/admin/orders/{$order->id}")
            ->assertSee('1Z999')
            ->assertSee('Olive Owner')
            ->assertSee('标记为已完成')
            ->assertDontSee('标记为已发货');

        $this->post("/admin/orders/{$order->id}/complete")->assertSessionHas('success');
        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);
    }

    public function test_pending_orders_cannot_be_shipped_but_can_be_canceled(): void
    {
        $product = Product::factory()->create(['price' => 2000, 'quantity' => 5]);
        $order = $this->placeTestOrder(product: $product, quantity: 2);
        $this->assertSame(3, $product->fresh()->quantity);

        $this->get("/admin/orders/{$order->id}")->assertDontSee('标记为已发货')->assertDontSee('记录退款');

        $this->post("/admin/orders/{$order->id}/ship")->assertSessionHas('error', '订单状态已变化，请刷新页面后再操作。');
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);

        $this->post("/admin/orders/{$order->id}/cancel", ['note' => 'Duplicate order'])->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(OrderStatus::Canceled, $order->status);
        $this->assertSame('Duplicate order', $order->history->last()->note);
        $this->assertSame(5, $product->fresh()->quantity);
    }

    public function test_refunds_are_recorded_with_a_note(): void
    {
        $order = $this->paidOrder();

        $this->post("/admin/orders/{$order->id}/refund", ['note' => 'Refunded in Stripe'])->assertSessionHas('success');

        $this->assertSame(OrderStatus::Refunded, $order->fresh()->status);
        $this->assertSame('Refunded in Stripe', $order->fresh()->history->last()->note);
    }

    public function test_fulfillment_staff_can_ship_but_not_cancel_or_refund(): void
    {
        $order = $this->paidOrder();
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');

        $this->get("/admin/orders/{$order->id}")
            ->assertOk()
            ->assertSee('标记为已发货')
            ->assertDontSee('取消订单')
            ->assertDontSee('记录退款');

        $this->post("/admin/orders/{$order->id}/cancel")->assertForbidden();
        $this->post("/admin/orders/{$order->id}/refund")->assertForbidden();
        $this->post("/admin/orders/{$order->id}/ship")->assertRedirect();
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
    }

    public function test_catalog_editors_cannot_see_orders(): void
    {
        $order = $this->placeTestOrder();
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');

        $this->get('/admin/orders')->assertForbidden();
        $this->get("/admin/orders/{$order->id}")->assertForbidden();
        $this->post("/admin/orders/{$order->id}/ship")->assertForbidden();
    }
}
