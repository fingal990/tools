<?php

namespace Tests\Feature\Payments;

use App\Enums\OrderStatus;
use App\Mail\LatePaymentAlert;
use App\Mail\OrderConfirmation;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Payment;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class StripeTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.stripe.secret_key' => 'sk_test_123',
            'payments.stripe.webhook_secret' => self::WEBHOOK_SECRET,
        ]);

        Http::preventStrayRequests();
        Mail::fake();
    }

    /**
     * @return array<string, mixed>
     */
    private function paidSession(Order $order, array $overrides = []): array
    {
        return [
            'id' => 'cs_test_1',
            'object' => 'checkout.session',
            'payment_status' => 'paid',
            'amount_total' => $order->total,
            'currency' => 'usd',
            'metadata' => ['order_id' => (string) $order->id],
            ...$overrides,
        ];
    }

    private function pendingStripePayment(Order $order): Payment
    {
        return $order->payments()->create([
            'gateway' => 'stripe',
            'reference' => 'cs_test_1',
            'amount' => $order->total,
            'currency' => 'USD',
            'status' => Payment::STATUS_PENDING,
        ]);
    }

    private function sendWebhook(array $event, ?int $timestamp = null, string $secret = self::WEBHOOK_SECRET): TestResponse
    {
        $payload = json_encode($event);
        $timestamp ??= time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        return $this->call('POST', '/webhooks/stripe', server: [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], content: $payload);
    }

    public function test_paying_redirects_to_stripe_checkout_for_the_order_total(): void
    {
        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1']),
        ]);
        $order = $this->placeTestOrder(gateway: 'stripe');

        $this->post(route('orders.pay', $order), ['payment_method' => 'stripe'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');

        Http::assertSent(function (Request $request) use ($order) {
            return $request->hasHeader('Authorization', 'Bearer sk_test_123')
                && $request['mode'] === 'payment'
                && (int) $request['line_items'][0]['price_data']['unit_amount'] === $order->total
                && $request['line_items'][0]['price_data']['currency'] === 'usd'
                && $request['metadata']['order_id'] === (string) $order->id
                && str_ends_with($request['success_url'], '?session_id={CHECKOUT_SESSION_ID}');
        });

        $payment = $order->payments()->sole();
        $this->assertSame('cs_test_1', $payment->reference);
        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
    }

    public function test_stripe_errors_send_the_customer_back_to_the_order(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'Invalid API key']], 401)]);
        $order = $this->placeTestOrder(gateway: 'stripe');

        $this->post(route('orders.pay', $order), ['payment_method' => 'stripe'])
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHasErrors('payment');

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_return_from_stripe_confirms_the_payment_with_the_api(): void
    {
        $order = $this->placeTestOrder(gateway: 'stripe');
        $this->pendingStripePayment($order);
        Http::fake(['api.stripe.com/v1/checkout/sessions/cs_test_1' => Http::response($this->paidSession($order))]);

        $this->get(route('payments.stripe.return', $order).'?session_id=cs_test_1')
            ->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame('stripe', $order->payment_method);
        $this->assertSame(Payment::STATUS_SUCCEEDED, $order->payments()->sole()->status);
        Mail::assertQueued(OrderConfirmation::class);
    }

    public function test_unpaid_sessions_leave_the_order_pending(): void
    {
        $order = $this->placeTestOrder(gateway: 'stripe');
        $this->pendingStripePayment($order);
        Http::fake(['api.stripe.com/*' => Http::response($this->paidSession($order, ['payment_status' => 'unpaid']))]);

        $this->get(route('payments.stripe.return', $order).'?session_id=cs_test_1');

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        Mail::assertNothingQueued();
    }

    public function test_unknown_session_ids_are_not_looked_up(): void
    {
        Http::fake();
        $order = $this->placeTestOrder(gateway: 'stripe');

        $this->get(route('payments.stripe.return', $order).'?session_id=cs_someone_else')
            ->assertRedirect(route('orders.show', $order));

        Http::assertNothingSent();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_a_wrong_amount_does_not_mark_the_order_paid(): void
    {
        $order = $this->placeTestOrder(gateway: 'stripe');
        $this->pendingStripePayment($order);
        Http::fake(['api.stripe.com/*' => Http::response($this->paidSession($order, ['amount_total' => 100]))]);

        $this->get(route('payments.stripe.return', $order).'?session_id=cs_test_1');

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_a_signed_webhook_marks_the_order_paid_once(): void
    {
        $order = $this->placeTestOrder(gateway: 'stripe');
        $this->pendingStripePayment($order);
        $event = ['type' => 'checkout.session.completed', 'data' => ['object' => $this->paidSession($order)]];

        $this->sendWebhook($event)->assertOk();
        $this->sendWebhook($event)->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(1, $order->payments()->count());
        $this->assertSame(1, $order->history()->where('to_status', OrderStatus::Paid)->count());
        Mail::assertQueued(OrderConfirmation::class, 1);
    }

    public function test_webhooks_with_a_bad_or_old_signature_are_rejected(): void
    {
        $order = $this->placeTestOrder(gateway: 'stripe');
        $event = ['type' => 'checkout.session.completed', 'data' => ['object' => $this->paidSession($order)]];

        $this->sendWebhook($event, secret: 'whsec_wrong')->assertStatus(400);
        $this->sendWebhook($event, timestamp: time() - 600)->assertStatus(400);
        $this->call('POST', '/webhooks/stripe', content: json_encode($event))->assertStatus(400);

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_a_late_payment_for_a_canceled_order_is_flagged_for_refund(): void
    {
        $order = $this->placeTestOrder(gateway: 'stripe');
        app(OrderService::class)->cancel($order, 'Payment was not completed in time.');
        $event = ['type' => 'checkout.session.completed', 'data' => ['object' => $this->paidSession($order)]];

        $this->sendWebhook($event)->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Canceled, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertStringContainsString('Refund it in Stripe', $order->history->last()->note);
        Mail::assertNothingQueued();
    }

    public function test_a_payment_for_an_order_paid_by_bank_transfer_is_kept_for_a_refund(): void
    {
        config(['shop.order_notification_email' => 'sales@shop.example']);
        $order = $this->placeTestOrder(gateway: 'stripe');
        $this->pendingStripePayment($order);
        $order->update(['deposit_amount' => 1350]);
        app(OrderService::class)->recordManualPayment($order, 1350, now(), 'HSBC-1', null, Admin::factory()->create());

        $event = ['type' => 'checkout.session.completed', 'data' => ['object' => $this->paidSession($order)]];
        $this->sendWebhook($event)->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::InProduction, $order->status);
        $this->assertNull($order->paid_at);
        $this->assertSame(1350, $order->amount_paid);
        $session = $order->payments()->where('reference', 'cs_test_1')->sole();
        $this->assertSame([Payment::STATUS_SUCCEEDED, Payment::KIND_UNAPPLIED], [$session->status, $session->kind]);
        $this->assertStringContainsString('Refund it in Stripe', $order->history->last()->note);
        Mail::assertQueued(LatePaymentAlert::class, fn (LatePaymentAlert $mail) => $mail->hasTo('sales@shop.example'));
        Mail::assertNotQueued(OrderConfirmation::class);
    }
}
