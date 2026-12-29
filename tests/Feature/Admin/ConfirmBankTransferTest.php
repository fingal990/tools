<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\OrderStatus;
use App\Enums\RolePreset;
use App\Mail\OrderConfirmation;
use App\Models\Admin;
use App\Models\Order;
use App\Payments\PaymentSettings;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * 订单详情 → 确认收款（银行转账）。
 */
class ConfirmBankTransferTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['payments.fake' => true]);
        app(StoreSettings::class)->save(['quote_bank_info' => 'SWIFT: HSBCHKHH']);
        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 7]]);
    }

    private function bankTransferOrder(): Order
    {
        return $this->placeTestOrder(gateway: 'bank_transfer');
    }

    public function test_staff_confirm_a_bank_transfer(): void
    {
        $admin = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Lily']);
        $this->actingAs($admin, 'admin');
        $order = $this->bankTransferOrder();

        $this->get("/admin/orders/{$order->id}")->assertOk()->assertSee('确认收款')->assertSee('确认收到银行转账');

        $this->post("/admin/orders/{$order->id}/confirm-payment", ['reference' => 'HSBC-20270111-889', 'note' => '到账 45 USD'])
            ->assertRedirect("/admin/orders/{$order->id}")
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertNull($order->expires_at);
        $payment = $order->payments()->sole();
        $this->assertSame(['bank_transfer', 'HSBC-20270111-889', $order->total, 'succeeded'], [$payment->gateway, $payment->reference, $payment->amount, $payment->status]);

        $history = $order->history()->where('to_status', OrderStatus::Paid)->sole();
        $this->assertSame($admin->id, $history->admin_id);
        $this->assertStringContainsString('HSBC-20270111-889', $history->note);
        $this->assertStringContainsString('到账 45 USD', $history->note);
        Mail::assertQueued(OrderConfirmation::class, fn (OrderConfirmation $mail) => $mail->hasTo($order->email));

        // 已付款后不能再确认
        $this->get("/admin/orders/{$order->id}")->assertDontSee('确认收到银行转账');
        $this->post("/admin/orders/{$order->id}/confirm-payment")->assertSessionHas('error');
        $this->assertSame(1, $order->payments()->count());

        app()->setLocale('en');
        $this->get(route('orders.show', $order))->assertSee('Thank you for your order!');
    }

    public function test_only_pending_bank_transfer_orders_can_be_confirmed(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $card = $this->placeTestOrder();
        $this->get("/admin/orders/{$card->id}")->assertOk()->assertDontSee('确认收到银行转账');
        $this->post("/admin/orders/{$card->id}/confirm-payment")->assertSessionHas('error');
        $this->assertSame(OrderStatus::Pending, $card->fresh()->status);

        $canceled = $this->bankTransferOrder();
        $canceled->update(['status' => OrderStatus::Canceled]);
        $this->post("/admin/orders/{$canceled->id}/confirm-payment")->assertSessionHas('error');
        $this->assertNull($canceled->fresh()->paid_at);
    }

    public function test_confirming_needs_its_own_permission(): void
    {
        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::OrdersView])->create(), 'admin');
        $order = $this->bankTransferOrder();

        $this->get("/admin/orders/{$order->id}")->assertOk()->assertDontSee('确认收到银行转账');
        $this->post("/admin/orders/{$order->id}/confirm-payment")->assertForbidden();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }
}
