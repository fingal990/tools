<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Mail\BankTransferReminder;
use App\Mail\BankTransferReminderAlert;
use App\Mail\OrderExpiredAlert;
use App\Mail\OrderPaymentExpired;
use App\Models\Order;
use App\Models\Product;
use App\Payments\BankTransferGateway;
use App\Payments\PaymentSettings;
use App\Services\OrderService;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * orders:expire-unpaid: payment reminders for bank transfer orders close to the deadline,
 * and e-mails when an unpaid order is canceled automatically.
 */
class PaymentRemindersTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['shop.order_notification_email' => 'sales@shop.example', 'payments.fake' => true]);
        app(StoreSettings::class)->save(['quote_bank_info' => "Beneficiary: Bright LED Ltd\nSWIFT/BIC Code: CHASHKHH"]);
        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 7, 'instructions' => 'Bank charges are paid by the buyer.']]);
    }

    private function transferOrder(?Product $product = null): Order
    {
        $order = $this->placeTestOrder(product: $product, gateway: 'bank_transfer');
        app(BankTransferGateway::class)->start($order);

        return $order->fresh();
    }

    public function test_transfer_orders_close_to_the_deadline_are_reminded_once(): void
    {
        $order = $this->transferOrder();

        $this->artisan('orders:expire-unpaid')->assertSuccessful();
        Mail::assertNotQueued(BankTransferReminder::class);
        $this->assertNull($order->fresh()->payment_reminder_sent_at);

        // 7-day window, reminder 24 hours before the deadline.
        $this->travel(6)->days();
        $this->travel(1)->hours();
        $this->artisan('orders:expire-unpaid')->expectsOutput('Sent 1 payment reminder.')->assertSuccessful();

        Mail::assertQueued(BankTransferReminder::class, 1);
        Mail::assertQueued(BankTransferReminder::class, fn (BankTransferReminder $mail) => $mail->hasTo('guest@example.com') && $mail->order->is($order));
        Mail::assertQueued(BankTransferReminderAlert::class, fn (BankTransferReminderAlert $mail) => $mail->hasTo('sales@shop.example'));
        $this->assertNotNull($order->fresh()->payment_reminder_sent_at);
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);

        $this->travel(1)->hours();
        $this->artisan('orders:expire-unpaid')->expectsOutput('Sent 0 payment reminders.')->assertSuccessful();
        Mail::assertQueued(BankTransferReminder::class, 1);
        Mail::assertQueued(BankTransferReminderAlert::class, 1);
    }

    public function test_the_reminder_is_in_english_with_the_amount_bank_details_deadline_and_order_link(): void
    {
        $order = $this->transferOrder();
        $this->travel(6)->days();
        $this->travel(2)->hours();

        app(OrderService::class)->sendPaymentReminders();

        app()->setLocale('en');
        $mail = null;
        Mail::assertQueued(BankTransferReminder::class, function (BankTransferReminder $queued) use (&$mail) {
            $mail = $queued;

            return true;
        });
        $html = $mail->render();
        $order->refresh();

        $this->assertSame("Payment reminder for order #{$order->number}", $mail->envelope()->subject);
        $this->assertStringContainsString('$45.00', $html);
        $this->assertStringContainsString('CHASHKHH', $html);
        $this->assertStringContainsString('Bright LED Ltd', $html);
        $this->assertStringContainsString('Bank charges are paid by the buyer.', $html);
        $this->assertStringContainsString($order->expires_at->format('M j, Y g:i A'), $html);
        $this->assertStringContainsString(e(route('orders.show', $order)), $html);
        $this->assertStringContainsString('Order #'.$order->number, $html);

        $alert = (new BankTransferReminderAlert($order))->render();
        $this->assertStringContainsString("/admin/orders/{$order->id}", $alert);
        $this->assertStringContainsString('已给顾客发付款提醒', $alert);
    }

    public function test_the_reminder_window_follows_the_bank_transfer_setting(): void
    {
        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 7, 'remind_hours' => 48]]);
        $order = $this->transferOrder();

        $this->travel(4)->days();
        $this->travel(23)->hours();
        $this->assertSame(0, app(OrderService::class)->sendPaymentReminders(), '49 hours left.');

        $this->travel(2)->hours();
        $this->assertSame(1, app(OrderService::class)->sendPaymentReminders(), '47 hours left.');
        $this->assertNotNull($order->fresh()->payment_reminder_sent_at);
    }

    public function test_card_orders_and_overdue_orders_get_no_reminder(): void
    {
        $card = $this->placeTestOrder();
        $overdue = $this->transferOrder();
        $overdue->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->travel(30)->minutes();

        $this->assertSame(0, app(OrderService::class)->sendPaymentReminders());
        $this->assertNull($card->fresh()->payment_reminder_sent_at);
        $this->assertNull($overdue->fresh()->payment_reminder_sent_at);
        Mail::assertNotQueued(BankTransferReminder::class);
    }

    public function test_a_new_payment_deadline_clears_the_reminder(): void
    {
        $order = $this->transferOrder();
        $this->travel(6)->days();
        $this->travel(1)->hours();
        app(OrderService::class)->sendPaymentReminders();
        $this->assertNotNull($order->fresh()->payment_reminder_sent_at);

        // Choosing bank transfer again on the order page gives a new 7-day window.
        $this->post(route('orders.pay', $order), ['payment_method' => 'bank_transfer'])->assertRedirect(route('orders.show', $order));
        $order->refresh();
        $this->assertNull($order->payment_reminder_sent_at);
        $this->assertTrue($order->expires_at->isAfter(now()->addDays(6)));

        $order->forceFill(['payment_reminder_sent_at' => now()])->save();

        // Trying a card resets the deadline too.
        $this->post(route('orders.pay', $order), ['payment_method' => 'fake'])->assertRedirect(route('payments.fake.show', $order));
        $this->assertNull($order->fresh()->payment_reminder_sent_at);
    }

    public function test_auto_cancel_emails_the_customer_and_the_shop(): void
    {
        $product = Product::factory()->create(['price' => 2000, 'quantity' => 10]);
        $order = $this->transferOrder($product);

        $this->travel(7)->days();
        $this->travel(1)->minutes();
        $this->artisan('orders:expire-unpaid')->expectsOutput('Canceled 1 unpaid order.')->assertSuccessful();

        $order->refresh();
        $this->assertSame(OrderStatus::Canceled, $order->status);
        $this->assertSame(10, $product->fresh()->quantity);

        Mail::assertQueued(OrderPaymentExpired::class, fn (OrderPaymentExpired $mail) => $mail->hasTo('guest@example.com') && $mail->order->is($order));
        Mail::assertQueued(OrderExpiredAlert::class, fn (OrderExpiredAlert $mail) => $mail->hasTo('sales@shop.example') && $mail->order->is($order));

        app()->setLocale('en');
        $customer = (new OrderPaymentExpired($order))->render();
        $this->assertSame("Your order #{$order->number} was canceled", (new OrderPaymentExpired($order))->envelope()->subject);
        $this->assertStringContainsString('#'.$order->number, $customer);
        $this->assertStringContainsString('canceled', $customer);
        $this->assertStringContainsString(e(route('orders.show', $order)), $customer);

        $alert = (new OrderExpiredAlert($order))->render();
        $this->assertStringContainsString('已自动取消', $alert);
        $this->assertStringContainsString("/admin/orders/{$order->id}", $alert);
    }

    public function test_no_shop_alert_without_a_notification_address(): void
    {
        config(['shop.order_notification_email' => null]);
        $this->transferOrder();
        $this->travel(6)->days();
        $this->travel(1)->hours();
        app(OrderService::class)->sendPaymentReminders();
        $this->travel(1)->days();
        app(OrderService::class)->expireUnpaid();

        Mail::assertQueued(BankTransferReminder::class, 1);
        Mail::assertQueued(OrderPaymentExpired::class, 1);
        Mail::assertNotQueued(BankTransferReminderAlert::class);
        Mail::assertNotQueued(OrderExpiredAlert::class);
    }

    public function test_expire_unpaid_counts_only_the_orders_it_canceled(): void
    {
        $first = $this->placeTestOrder();
        $second = $this->placeTestOrder();
        $this->travel(config('payments.pending_order_minutes') + 1)->minutes();

        // The second order is paid while the first one is being canceled.
        $paidMeanwhile = false;
        Event::listen('eloquent.updated: '.Order::class, function (Order $order) use ($first, $second, &$paidMeanwhile): void {
            if (! $paidMeanwhile && $order->is($first) && $order->status === OrderStatus::Canceled) {
                $paidMeanwhile = true;
                DB::table('orders')->where('id', $second->id)->update(['status' => OrderStatus::Paid->value, 'paid_at' => now(), 'expires_at' => null]);
            }
        });

        $this->assertSame(1, app(OrderService::class)->expireUnpaid());
        $this->assertSame(OrderStatus::Canceled, $first->fresh()->status);
        $this->assertSame(OrderStatus::Paid, $second->fresh()->status);
        Mail::assertQueued(OrderPaymentExpired::class, 1);
    }
}
