<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Payment;
use App\Payments\PaymentSettings;
use App\Services\OrderService;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * 订单详情 → 收款记录 / 登记收款，「生产中」标签，取消时提醒退款。后台的金额按中文格式显示成 US$。
 */
class RecordPaymentTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        app(StoreSettings::class)->save(['quote_bank_info' => 'SWIFT: HSBCHKHH']);
        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 7]]);
        $this->admin = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Lily']);
        $this->actingAs($this->admin, 'admin');
    }

    /**
     * $45.00 bank transfer order with a $13.50 deposit.
     */
    private function depositOrder(): Order
    {
        $order = $this->placeTestOrder(gateway: 'bank_transfer');
        $order->update(['deposit_amount' => 1350]);

        return $order->fresh();
    }

    private function recordDeposit(Order $order): void
    {
        app(OrderService::class)->recordManualPayment($order, 1350, now(), 'HSBC-1', null, $this->admin);
    }

    public function test_without_a_mail_server_the_messages_say_the_customer_mail_was_not_sent(): void
    {
        $order = $this->depositOrder();
        $page = "/admin/orders/{$order->id}";

        $this->post("{$page}/payments", ['amount' => '13.50', 'received_at' => now()->toDateString()])
            ->assertSessionHas('success', '已登记收款 US$13.50。订金已付清，订单变为「生产中」，发信服务器还没配好，订金到账邮件没有发出。');
        $this->post("{$page}/payments", ['amount' => '31.50', 'received_at' => now()->toDateString()])
            ->assertSessionHas('success', '已登记收款 US$31.50。订单已全部付清，变为「已付款」，可以发货了；发信服务器还没配好，付款确认邮件没有发出。');
        $this->post("{$page}/ship", ['tracking_number' => 'TRK-1'])
            ->assertSessionHas('success', '订单已标记为已发货。发信服务器还没配好，发货邮件没有发出。');
    }

    public function test_staff_record_the_deposit_and_then_the_balance(): void
    {
        // 发信服务器配好了：提示说顾客会收到邮件
        config(['mail.default' => 'smtp']);
        $order = $this->depositOrder();
        $page = "/admin/orders/{$order->id}";

        $this->get($page)
            ->assertOk()
            ->assertSee('收款记录')
            ->assertSeeInOrder(['订金', '$13.50', '尾款', '$31.50', '已收', '$0.00', '待收', '$45.00'])
            ->assertSee("'record-payment'", false)
            ->assertSee('name="amount"', false)
            ->assertSee('value="13.50"', false)
            ->assertSee('value="'.now()->toDateString().'"', false)
            ->assertSee('还没有收到付款');

        $this->post("{$page}/payments", ['amount' => '13.50', 'received_at' => now()->toDateString(), 'reference' => 'HSBC-1', 'note' => '客户付了 30% 订金'])
            ->assertRedirect($page)
            ->assertSessionHas('success', '已登记收款 US$13.50。订金已付清，订单变为「生产中」，顾客会收到订金到账邮件。');

        $order->refresh();
        $this->assertSame(OrderStatus::InProduction, $order->status);
        $this->assertSame(1350, $order->amount_paid);

        $this->get($page)
            ->assertOk()
            ->assertSee('生产中')
            ->assertDontSee('标记为已发货')
            ->assertSeeInOrder(['HSBC-1', 'Lily', '客户付了 30% 订金'])
            ->assertSee('value="31.50"', false);

        $this->post("{$page}/ship")->assertSessionHas('error');
        $this->assertSame(OrderStatus::InProduction, $order->fresh()->status);

        $this->post("{$page}/payments", ['amount' => '31.50', 'received_at' => now()->toDateString(), 'reference' => 'HSBC-2'])
            ->assertSessionHas('success', '已登记收款 US$31.50。订单已全部付清，变为「已付款」，可以发货了；顾客会收到付款确认邮件。');

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(Payment::KIND_BALANCE, $order->payments()->first()->kind);

        $this->get($page)->assertSee('标记为已发货')->assertDontSee("'record-payment'", false);
        $this->post("{$page}/ship")->assertSessionHas('success');
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
    }

    /**
     * While the deposit is due, the header's payment button records it (登记收款, prefilled with the deposit)
     * instead of 确认收款, which would book the whole total at once. After the deposit 确认收款 takes the balance.
     */
    public function test_the_header_records_the_deposit_instead_of_confirming_the_whole_total(): void
    {
        $order = $this->depositOrder();
        $opensRecordPayment = "\$dispatch('open-modal', 'record-payment')";

        $html = $this->get("/admin/orders/{$order->id}")->assertOk()->assertDontSee('确认收到银行转账')->getContent();
        $this->assertSame(2, substr_count($html, $opensRecordPayment), 'header button and the 收款记录 card button');

        $this->recordDeposit($order);

        $html = $this->get("/admin/orders/{$order->id}")->assertOk()->assertSee('确认收到银行转账')->getContent();
        $this->assertSame(1, substr_count($html, $opensRecordPayment));
    }

    /**
     * A bank transfer has no provider dashboard to refund in: 记录退款 asks staff to transfer the money back.
     */
    public function test_refunding_a_bank_transfer_order_asks_to_transfer_the_money_back(): void
    {
        $order = $this->depositOrder();
        $this->recordDeposit($order);
        app(OrderService::class)->recordManualPayment($order->fresh(), 3150, now(), 'HSBC-2', null, $this->admin);

        $this->get("/admin/orders/{$order->id}")
            ->assertOk()
            ->assertSee('记录退款')
            ->assertSee('请先把已收的 US$45.00 通过银行转账退给顾客，再在这里记录。')
            ->assertDontSee('Bank transfer (T/T) 后台');
    }

    public function test_a_payment_below_the_deposit_keeps_the_order_waiting(): void
    {
        $order = $this->depositOrder();

        $this->post("/admin/orders/{$order->id}/payments", ['amount' => '5', 'received_at' => now()->toDateString()])
            ->assertSessionHas('success', '已登记收款 US$5.00。订金还差 US$8.50，订单仍是「待付款」。');

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->get("/admin/orders/{$order->id}")->assertSee('value="8.50"', false);
    }

    public function test_amounts_above_what_is_due_and_future_dates_are_rejected(): void
    {
        $order = $this->depositOrder();
        $url = "/admin/orders/{$order->id}/payments";

        $this->post($url, ['amount' => '45.01', 'received_at' => now()->toDateString()])->assertSessionHasErrorsIn('recordPayment', 'amount');
        $this->post($url, ['amount' => '0', 'received_at' => now()->toDateString()])->assertSessionHasErrorsIn('recordPayment', 'amount');
        $this->post($url, ['amount' => '10', 'received_at' => now()->addDays(3)->toDateString()])->assertSessionHasErrorsIn('recordPayment', 'received_at');
        $this->post($url, ['amount' => '', 'received_at' => ''])->assertSessionHasErrorsIn('recordPayment', ['amount', 'received_at']);

        $this->assertSame(0, $order->payments()->count());

        // Back on the order page the dialog opens again with the message.
        $this->from("/admin/orders/{$order->id}")
            ->followingRedirects()
            ->post($url, ['amount' => '45.01', 'received_at' => now()->toDateString()])
            ->assertSee('收款金额不能超过待收的 US$45.00。')
            ->assertSee('value="45.01"', false);
    }

    public function test_confirm_payment_collects_whatever_is_still_due(): void
    {
        $order = $this->depositOrder();
        $this->recordDeposit($order);

        $this->get("/admin/orders/{$order->id}")->assertSee('确认收到银行转账')->assertSee('确认已收到 US$31.50');

        $this->post("/admin/orders/{$order->id}/confirm-payment", ['reference' => 'HSBC-9'])->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $balance = $order->payments()->first();
        $this->assertSame([Payment::KIND_BALANCE, 3150, 'HSBC-9'], [$balance->kind, $balance->amount, $balance->reference]);
    }

    public function test_the_production_tab_lists_orders_in_production(): void
    {
        $inProduction = $this->depositOrder();
        $this->recordDeposit($inProduction);
        $pending = $this->placeTestOrder();

        $tabs = $this->get('/admin/orders')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#待付款\s*<span[^>]*>1</span>#u', $tabs);
        $this->assertMatchesRegularExpression('#生产中\s*<span[^>]*>1</span>#u', $tabs);
        $this->assertMatchesRegularExpression('#待发货\s*<span[^>]*>0</span>#u', $tabs);

        $this->get('/admin/orders?tab=production')
            ->assertOk()
            ->assertSee('#'.$inProduction->number)
            ->assertDontSee('#'.$pending->number)
            ->assertSee('已收 US$13.50');
    }

    public function test_canceling_an_order_with_money_received_reminds_to_refund_it(): void
    {
        $order = $this->depositOrder();
        $this->recordDeposit($order);

        $this->get("/admin/orders/{$order->id}")->assertSee('取消订单')->assertSee('记得退还已收的 US$13.50');

        $this->post("/admin/orders/{$order->id}/cancel", ['note' => 'Customer changed plans.'])->assertSessionHas('success');
        $this->assertSame(OrderStatus::Canceled, $order->fresh()->status);
    }
}
