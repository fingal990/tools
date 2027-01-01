<?php

namespace Tests\Feature\Payments;

use App\Enums\OrderStatus;
use App\Mail\OrderConfirmation;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Payment;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class PayPalTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private const API = 'api-m.sandbox.paypal.com';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.paypal.client_id' => 'client-id',
            'payments.paypal.client_secret' => 'client-secret',
            'payments.paypal.mode' => 'sandbox',
        ]);

        Http::preventStrayRequests();
        Mail::fake();
    }

    /**
     * @return array<string, mixed>
     */
    private function completedCapture(Order $order, ?int $amount = null): array
    {
        return [
            'id' => 'PAYPAL-ORDER-1',
            'status' => 'COMPLETED',
            'purchase_units' => [[
                'reference_id' => (string) $order->id,
                'payments' => [
                    'captures' => [[
                        'id' => 'CAPTURE-1',
                        'status' => 'COMPLETED',
                        'custom_id' => (string) $order->id,
                        'amount' => ['currency_code' => 'USD', 'value' => number_format(($amount ?? $order->total) / 100, 2, '.', '')],
                    ]],
                ],
            ]],
        ];
    }

    private function pendingPayPalPayment(Order $order): Payment
    {
        return $order->payments()->create([
            'gateway' => 'paypal',
            'reference' => 'PAYPAL-ORDER-1',
            'amount' => $order->total,
            'currency' => 'USD',
            'status' => Payment::STATUS_PENDING,
        ]);
    }

    public function test_paying_redirects_to_paypal_approval(): void
    {
        Http::fake([
            self::API.'/v1/oauth2/token' => Http::response(['access_token' => 'token-abc', 'expires_in' => 32400]),
            self::API.'/v2/checkout/orders' => Http::response([
                'id' => 'PAYPAL-ORDER-1',
                'status' => 'PAYER_ACTION_REQUIRED',
                'links' => [
                    ['rel' => 'self', 'href' => 'https://'.self::API.'/v2/checkout/orders/PAYPAL-ORDER-1'],
                    ['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PAYPAL-ORDER-1'],
                ],
            ], 201),
        ]);
        $order = $this->placeTestOrder(gateway: 'paypal');

        $this->post(route('orders.pay', $order), ['payment_method' => 'paypal'])
            ->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=PAYPAL-ORDER-1');

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/v2/checkout/orders')
            && $request->hasHeader('Authorization', 'Bearer token-abc')
            && $request['purchase_units'][0]['amount']['value'] === '45.00'
            && $request['purchase_units'][0]['custom_id'] === (string) $order->id);

        $this->assertSame('PAYPAL-ORDER-1', $order->payments()->sole()->reference);
    }

    public function test_return_captures_the_payment(): void
    {
        $order = $this->placeTestOrder(gateway: 'paypal');
        $this->pendingPayPalPayment($order);
        Http::fake([
            self::API.'/v1/oauth2/token' => Http::response(['access_token' => 'token-abc', 'expires_in' => 32400]),
            self::API.'/v2/checkout/orders/PAYPAL-ORDER-1/capture' => Http::response($this->completedCapture($order), 201),
        ]);

        $this->get(route('payments.paypal.return', $order).'?token=PAYPAL-ORDER-1')
            ->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame('paypal', $order->payment_method);
        Mail::assertQueued(OrderConfirmation::class);
        Http::assertSent(fn (Request $request) => $request->hasHeader('PayPal-Request-Id'));
    }

    public function test_a_failed_capture_keeps_the_order_pending(): void
    {
        $order = $this->placeTestOrder(gateway: 'paypal');
        $this->pendingPayPalPayment($order);
        Http::fake([
            self::API.'/v1/oauth2/token' => Http::response(['access_token' => 'token-abc', 'expires_in' => 32400]),
            self::API.'/v2/checkout/orders/PAYPAL-ORDER-1/capture' => Http::response(['name' => 'UNPROCESSABLE_ENTITY'], 422),
            self::API.'/v2/checkout/orders/PAYPAL-ORDER-1' => Http::response(['id' => 'PAYPAL-ORDER-1', 'status' => 'APPROVED']),
        ]);

        $this->get(route('payments.paypal.return', $order).'?token=PAYPAL-ORDER-1')
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHasErrors('payment');

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_canceled_orders_are_not_captured(): void
    {
        Http::fake();
        $order = $this->placeTestOrder(gateway: 'paypal');
        $this->pendingPayPalPayment($order);
        app(OrderService::class)->cancel($order);

        $this->get(route('payments.paypal.return', $order).'?token=PAYPAL-ORDER-1')
            ->assertSessionHasErrors('payment');

        Http::assertNothingSent();
    }

    public function test_orders_paid_by_bank_transfer_are_not_captured(): void
    {
        Http::fake();
        $order = $this->placeTestOrder(gateway: 'paypal');
        $this->pendingPayPalPayment($order);
        $order->update(['deposit_amount' => 1350]);
        app(OrderService::class)->recordManualPayment($order, 1350, now(), 'HSBC-1', null, Admin::factory()->create());

        $this->get(route('payments.paypal.return', $order).'?token=PAYPAL-ORDER-1')
            ->assertSessionHasErrors('payment');

        Http::assertNothingSent();
        $this->assertSame(OrderStatus::InProduction, $order->fresh()->status);
    }

    public function test_unknown_paypal_tokens_are_ignored(): void
    {
        Http::fake();
        $order = $this->placeTestOrder(gateway: 'paypal');

        $this->get(route('payments.paypal.return', $order).'?token=SOMEONE-ELSE')
            ->assertRedirect(route('orders.show', $order));

        Http::assertNothingSent();
    }
}
