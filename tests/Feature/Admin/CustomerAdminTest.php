<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Address;
use App\Models\Admin;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class CustomerAdminTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    public function test_the_list_shows_orders_and_money_spent(): void
    {
        $customer = User::factory()->create(['name' => 'Jane Buyer']);
        $paid = $this->placeTestOrder($customer);
        app(OrderService::class)->markPaid($paid, 'fake', 'test-1', $paid->total, 'USD');
        $this->placeTestOrder($customer);
        User::factory()->unverified()->create(['name' => 'Nobody Yet']);

        $this->get('/admin/customers')
            ->assertOk()
            ->assertSee('Jane Buyer')
            ->assertSee('$45.00')
            ->assertDontSee('$90.00');

        $this->get('/admin/customers?sort=spent&dir=desc')->assertSeeInOrder(['Jane Buyer', 'Nobody Yet']);
        $this->get('/admin/customers?verified=no')->assertSee('Nobody Yet')->assertDontSee('Jane Buyer');
        $this->get('/admin/customers?q=buyer')->assertSee('Jane Buyer')->assertDontSee('Nobody Yet');
    }

    public function test_the_edit_page_counts_the_account_orders_and_links_to_the_customer_page(): void
    {
        $customer = User::factory()->create(['email' => 'guest@example.com']);
        $this->placeTestOrder($customer);
        app(OrderService::class)->cancel($this->placeTestOrder($customer));
        // 同一个邮箱以游客身份下的单、别的客户的单都不算
        $this->placeTestOrder();
        $this->placeTestOrder(User::factory()->create());

        $html = $this->get(route('admin.customers.edit', $customer))->assertOk()
            ->assertSeeText('2 笔订单')
            ->assertSeeText('这位客户登录账号后下的订单 2 笔')
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<a href="'.preg_quote(route('admin.customers.show', $customer), '/').'"[^>]*>\s*<span[^>]*>在客户详情页查看订单<\/span>/u',
            $html,
        );

        $this->get(route('admin.customers.create'))->assertOk()->assertDontSeeText('订单概览');
    }

    public function test_the_customer_page_shows_addresses_and_orders(): void
    {
        $customer = User::factory()->create();
        Address::factory()->for($customer)->create(['line1' => '42 Harbour Rd', 'is_default' => true]);
        $order = $this->placeTestOrder($customer);

        $this->get("/admin/customers/{$customer->id}")
            ->assertOk()
            ->assertSee($customer->email)
            ->assertSee('42 Harbour Rd')
            ->assertSee('默认地址')
            ->assertSee('#'.$order->number)
            ->assertSee(route('admin.orders.show', $order), false);
    }

    public function test_orders_link_to_their_customer(): void
    {
        $customer = User::factory()->create();
        $order = $this->placeTestOrder($customer);

        $this->get("/admin/orders/{$order->id}")
            ->assertOk()
            ->assertSee(route('admin.customers.show', $customer), false);
    }

    public function test_admins_can_send_a_password_reset_email(): void
    {
        Notification::fake();
        $customer = User::factory()->create();

        $this->post("/admin/customers/{$customer->id}/password-reset")->assertSessionHas('success');

        Notification::assertSentTo($customer, ResetPassword::class);
    }

    public function test_fulfillment_staff_cannot_see_customers(): void
    {
        $customer = User::factory()->create();
        $order = $this->placeTestOrder($customer);
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');

        $this->get("/admin/customers/{$customer->id}")->assertForbidden();
        $this->post("/admin/customers/{$customer->id}/password-reset")->assertForbidden();
        // 订单页上的顾客名不是链接
        $this->get("/admin/orders/{$order->id}")->assertOk()->assertDontSee(route('admin.customers.show', $customer), false);
    }
}
