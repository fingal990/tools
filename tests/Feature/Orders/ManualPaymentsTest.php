<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Mail\DepositReceived;
use App\Mail\LatePaymentAlert;
use App\Mail\NewOrderAlert;
use App\Mail\OrderConfirmation;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Payments\PaymentSettings;
use App\Services\OrderService;
use App\Support\SalesReport;
use App\Support\StoreSettings;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * Payments recorded by staff (登记收款): deposit → 生产中, balance → 已付款, and what depends on it.
 */
class ManualPaymentsTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private OrderService $orders;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['shop.order_notification_email' => 'sales@shop.example']);
        app(StoreSettings::class)->save(['quote_bank_info' => "Beneficiary: Bright LED Ltd\nSWIFT/BIC Code: CHASHKHH"]);
        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 7]]);
        $this->orders = app(OrderService::class);
        $this->admin = Admin::factory()->create(['name' => 'Lily']);
    }

    /**
     * A $45.00 bank transfer order with a $13.50 deposit (30 %).
     */
    private function depositOrder(?Product $product = null): Order
    {
        $order = $this->placeTestOrder(product: $product, gateway: 'bank_transfer');
        $order->update(['deposit_amount' => 1350]);

        return $order->fresh();
    }

    private function record(Order $order, int $amount, ?string $reference = null, ?string $note = null, ?CarbonInterface $receivedAt = null): Payment
    {
        return $this->orders->recordManualPayment($order, $amount, $receivedAt ?? now(), $reference, $note, $this->admin);
    }

    public function test_the_deposit_starts_production_and_the_balance_completes_the_payment(): void
    {
        $order = $this->depositOrder();

        $this->record($order, 1350, 'HSBC-1', 'Deposit 30%', now()->subDay()->startOfDay());

        $order->refresh();
        $this->assertSame(OrderStatus::InProduction, $order->status);
        $this->assertSame(1350, $order->amount_paid);
        $this->assertNotNull($order->deposit_paid_at);
        $this->assertNull($order->paid_at);
        $this->assertNull($order->expires_at);

        $deposit = $order->payments()->sole();
        $this->assertSame(
            ['bank_transfer', Payment::KIND_DEPOSIT, 1350, Payment::STATUS_SUCCEEDED, 'HSBC-1', 'Deposit 30%', $this->admin->id],
            [$deposit->gateway, $deposit->kind, $deposit->amount, $deposit->status, $deposit->reference, $deposit->note, $deposit->admin_id],
        );
        $this->assertSame(now()->subDay()->toDateString(), $deposit->received_at->toDateString());

        Mail::assertQueued(DepositReceived::class, fn (DepositReceived $mail) => $mail->hasTo($order->email));
        Mail::assertNotQueued(OrderConfirmation::class);
        Mail::assertNotQueued(NewOrderAlert::class);

        try {
            $this->orders->ship($order);
            $this->fail('An order in production cannot be shipped.');
        } catch (InvalidArgumentException) {
            $this->assertSame(OrderStatus::InProduction, $order->fresh()->status);
        }

        $this->record($order, 3150, 'HSBC-2');

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(4500, $order->amount_paid);
        $this->assertSame(Payment::KIND_BALANCE, $order->payments()->first()->kind);

        Mail::assertQueued(OrderConfirmation::class, fn (OrderConfirmation $mail) => $mail->hasTo($order->email));
        Mail::assertQueued(NewOrderAlert::class, fn (NewOrderAlert $mail) => $mail->hasTo('sales@shop.example'));
        Mail::assertQueued(DepositReceived::class, 1);

        $history = $order->history()->get();
        $this->assertSame([OrderStatus::Pending, OrderStatus::InProduction, OrderStatus::Paid], $history->pluck('to_status')->all());
        $this->assertStringContainsString('Deposit received: $13.50', $history[1]->note);
        $this->assertStringContainsString('HSBC-1', $history[1]->note);
        $this->assertStringContainsString('Balance due: $31.50', $history[1]->note);
        $this->assertStringContainsString('Balance received: $31.50', $history[2]->note);
        $this->assertStringContainsString('HSBC-2', $history[2]->note);
        $this->assertSame([$this->admin->id, $this->admin->id], [$history[1]->admin_id, $history[2]->admin_id]);

        $this->orders->ship($order);
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
    }

    public function test_a_payment_below_the_deposit_is_recorded_but_the_order_stays_pending(): void
    {
        $order = $this->depositOrder();

        $this->record($order, 500, note: 'First part');

        $order->refresh();
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(500, $order->amount_paid);
        $this->assertNull($order->deposit_paid_at);
        $this->assertNull($order->expires_at, 'Money arrived, so the order no longer expires.');
        $this->assertSame(Payment::KIND_DEPOSIT, $order->payments()->sole()->kind);

        $entry = $order->history()->get()->last();
        $this->assertSame([OrderStatus::Pending, OrderStatus::Pending, $this->admin->id], [$entry->from_status, $entry->to_status, $entry->admin_id]);
        $this->assertStringContainsString('$5.00', $entry->note);
        $this->assertStringContainsString('First part', $entry->note);
        Mail::assertNothingQueued();

        $this->record($order, 850);

        $this->assertSame(OrderStatus::InProduction, $order->fresh()->status);
        Mail::assertQueued(DepositReceived::class, 1);
    }

    public function test_a_part_payment_without_a_deposit_keeps_the_order_pending_and_stops_the_deadline(): void
    {
        $product = Product::factory()->create(['price' => 2000, 'quantity' => 10]);
        $order = $this->placeTestOrder(product: $product, gateway: 'bank_transfer');

        $this->record($order, 1000);

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertSame(Payment::KIND_PARTIAL, $order->payments()->sole()->kind);

        $order->update(['expires_at' => now()->addHour()]);
        $this->assertSame(0, $this->orders->sendPaymentReminders(), 'No reminder once money has arrived.');

        $this->travel(8)->days();
        $this->assertSame(0, $this->orders->expireUnpaid());
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertSame(8, $product->fresh()->quantity);

        $this->record($order->fresh(), 3500);

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(Payment::KIND_BALANCE, $order->payments()->first()->kind);
    }

    public function test_orders_in_production_never_expire(): void
    {
        $order = $this->depositOrder();
        $this->record($order, 1350);
        $order->update(['expires_at' => now()->subHour()]);

        $this->assertSame(0, $this->orders->expireUnpaid());
        $this->assertSame(OrderStatus::InProduction, $order->fresh()->status);
    }

    public function test_over_payments_and_closed_orders_are_rejected(): void
    {
        $order = $this->depositOrder();

        foreach ([0, -100, 4501] as $amount) {
            try {
                $this->record($order, $amount);
                $this->fail("{$amount} should be rejected.");
            } catch (InvalidArgumentException) {
                $this->assertSame(0, $order->fresh()->amount_paid);
            }
        }

        $this->record($order, 4500);
        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(Payment::KIND_FULL, $order->payments()->sole()->kind);

        try {
            $this->record($order, 100);
            $this->fail('A paid order takes no more payments.');
        } catch (InvalidArgumentException) {
            $this->assertSame(4500, $order->fresh()->amount_paid);
        }

        $canceled = $this->placeTestOrder(gateway: 'bank_transfer');
        $this->orders->cancel($canceled);
        $this->expectException(InvalidArgumentException::class);
        $this->record($canceled, 100);
    }

    public function test_canceling_after_money_arrived_reminds_to_refund_it(): void
    {
        $product = Product::factory()->create(['price' => 2000, 'quantity' => 5]);
        $order = $this->depositOrder($product);
        $this->record($order, 1350);

        $this->orders->cancel($order, 'Customer changed plans.');

        $order->refresh();
        $this->assertSame(OrderStatus::Canceled, $order->status);
        $this->assertSame('Customer changed plans. Refund the $13.50 already received.', $order->history->last()->note);
        $this->assertSame(5, $product->fresh()->quantity);
    }

    public function test_the_deposit_mail_says_what_arrived_and_what_is_still_due(): void
    {
        $order = $this->depositOrder();

        // Staff record payments in the admin, where the locale is Chinese.
        app()->setLocale('zh_CN');
        $this->record($order, 1350);

        Mail::assertQueued(DepositReceived::class, function (DepositReceived $mail) use ($order): bool {
            $html = $mail->render();

            return $mail->hasTo($order->email)
                && $mail->envelope()->subject === "Deposit received for order #{$order->number}"
                && str_contains($html, 'we have received your deposit')
                && str_contains($html, '$13.50')
                && str_contains($html, '$31.50')
                && str_contains($html, 'CHASHKHH')
                && str_contains($html, route('orders.show', $order))
                && str_contains($html, 'All rights reserved.');
        });
    }

    public function test_revenue_counts_only_fully_paid_orders(): void
    {
        $order = $this->depositOrder();
        $report = app(SalesReport::class);

        $this->record($order, 1350);
        $this->assertSame(0, $report->revenue(now()->subDay(), now()->addMinute()));
        $this->assertSame(0, $report->orderCount(now()->subDay(), now()->addMinute()));

        $this->record($order, 3150);
        $this->assertSame(4500, $report->revenue(now()->subDay(), now()->addMinute()));
    }

    public function test_an_online_payment_for_an_order_in_production_is_only_recorded(): void
    {
        $order = $this->depositOrder();
        $this->record($order, 1350);

        $this->assertTrue($this->orders->markPaid($order, 'stripe', 'cs_late', 4500, 'USD'));

        $order->refresh();
        $this->assertSame(OrderStatus::InProduction, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertSame(1350, $order->amount_paid, 'Not counted towards the balance: it has to be refunded.');

        $late = $order->payments()->where('reference', 'cs_late')->sole();
        $this->assertSame([Payment::STATUS_SUCCEEDED, Payment::KIND_UNAPPLIED, 4500], [$late->status, $late->kind, $late->amount]);

        $entry = $order->history->last();
        $this->assertSame([OrderStatus::InProduction, OrderStatus::InProduction], [$entry->from_status, $entry->to_status]);
        $this->assertStringContainsString('Refund it in Stripe', $entry->note);

        Mail::assertQueued(LatePaymentAlert::class, fn (LatePaymentAlert $mail) => $mail->hasTo('sales@shop.example')
            && str_contains($mail->render(), 'Stripe'));
        Mail::assertNotQueued(OrderConfirmation::class);

        // The balance is still collected as usual.
        $this->record($order, 3150);
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }
}
