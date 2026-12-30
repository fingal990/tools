<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Stripe Checkout: the customer pays on a page hosted by Stripe.
 *
 * @see https://docs.stripe.com/api/checkout/sessions
 */
class StripeGateway implements PaymentGateway
{
    /**
     * Checkout sessions stay open this long (Stripe allows 30 min to 24 h).
     */
    public const SESSION_MINUTES = 60;

    /**
     * Webhooks older than this are rejected to stop replayed requests.
     */
    private const WEBHOOK_TOLERANCE_SECONDS = 300;

    public function __construct(private PaymentSettings $settings) {}

    public function id(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Credit or debit card, Apple Pay, Google Pay';
    }

    public function description(): ?string
    {
        return null;
    }

    public function isConfigured(): bool
    {
        return filled(config('payments.stripe.secret_key'));
    }

    public function isAvailable(): bool
    {
        return $this->isConfigured() && $this->settings->isEnabled($this->id());
    }

    public function start(Order $order): string
    {
        $order->loadMissing('items');

        $session = $this->send(fn (PendingRequest $http) => $http->asForm()->post('checkout/sessions', [
            'mode' => 'payment',
            'customer_email' => $order->email,
            'client_reference_id' => (string) $order->id,
            'metadata' => ['order_id' => (string) $order->id],
            'payment_intent_data' => [
                'description' => "Order #{$order->number}",
                'metadata' => ['order_id' => (string) $order->id],
            ],
            // One line for the whole order, so Stripe charges exactly our total.
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($order->currency),
                    'unit_amount' => $order->total,
                    'product_data' => [
                        'name' => config('app.name')." order #{$order->number}",
                        'description' => $this->describe($order),
                    ],
                ],
            ]],
            // {CHECKOUT_SESSION_ID} is filled in by Stripe, so it must not be URL-encoded.
            'success_url' => route('payments.stripe.return', $order).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('orders.show', $order),
            'expires_at' => now()->addMinutes(self::SESSION_MINUTES)->timestamp,
        ]));

        $order->payments()->create([
            'gateway' => $this->id(),
            'reference' => $session['id'],
            'amount' => $order->total,
            'currency' => $order->currency,
            'status' => Payment::STATUS_PENDING,
        ]);

        return $session['url'];
    }

    /**
     * The Stripe account the secret key belongs to (connection test in 系统设置 → 支付方式).
     *
     * @return array<string, mixed>
     */
    public function account(): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('account'));
    }

    /**
     * A Checkout session for the admin's test payment: not linked to any order, marked
     * metadata.admin_test so the webhook ignores it.
     *
     * @return array<string, mixed>
     */
    public function createTestSession(int $amount, string $currency, string $successUrl, string $cancelUrl): array
    {
        return $this->send(fn (PendingRequest $http) => $http->asForm()->post('checkout/sessions', [
            'mode' => 'payment',
            'metadata' => ['admin_test' => '1'],
            'payment_intent_data' => [
                'description' => config('app.name').' test payment',
                'metadata' => ['admin_test' => '1'],
            ],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($currency),
                    'unit_amount' => $amount,
                    'product_data' => ['name' => config('app.name').' test payment'],
                ],
            ]],
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
            // Stripe's minimum session lifetime.
            'expires_at' => now()->addMinutes(31)->timestamp,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveSession(string $sessionId): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('checkout/sessions/'.rawurlencode($sessionId)));
    }

    /**
     * Checks the Stripe-Signature header and returns the decoded event,
     * or null when the request did not come from Stripe.
     *
     * @see https://docs.stripe.com/webhooks#verify-manually
     *
     * @return array<string, mixed>|null
     */
    public function verifyWebhook(string $payload, ?string $signatureHeader): ?array
    {
        $secret = config('payments.stripe.webhook_secret');

        if (blank($secret) || blank($signatureHeader)) {
            return null;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if (! ctype_digit((string) $timestamp) || abs(time() - (int) $timestamp) > self::WEBHOOK_TOLERANCE_SECONDS) {
            return null;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                $event = json_decode($payload, true);

                return is_array($event) ? $event : null;
            }
        }

        return null;
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     */
    private function send(callable $request): array
    {
        $http = Http::baseUrl('https://api.stripe.com/v1/')
            ->withToken(config('payments.stripe.secret_key'))
            ->acceptJson()
            ->timeout(20);

        try {
            return $request($http)->throw()->json();
        } catch (ConnectionException|RequestException $e) {
            throw new PaymentException('Stripe request failed: '.$e->getMessage(), previous: $e);
        }
    }

    private function describe(Order $order): string
    {
        return Str::limit(
            $order->items->map(fn (OrderItem $item) => "{$item->quantity} × {$item->name}")->implode(', '),
            400,
        );
    }
}
