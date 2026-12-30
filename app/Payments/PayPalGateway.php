<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * PayPal Checkout with the Orders v2 API. The customer approves the
 * payment on PayPal, comes back, and we capture it server-side.
 *
 * @see https://developer.paypal.com/docs/api/orders/v2/
 */
class PayPalGateway implements PaymentGateway
{
    /**
     * custom_id of the admin's test payments.
     */
    public const TEST_PAYMENT_ID = 'admin-test';

    public function __construct(private PaymentSettings $settings) {}

    public function id(): string
    {
        return 'paypal';
    }

    public function label(): string
    {
        return 'PayPal';
    }

    public function description(): ?string
    {
        return null;
    }

    public function isConfigured(): bool
    {
        return filled(config('payments.paypal.client_id')) && filled(config('payments.paypal.client_secret'));
    }

    public function isAvailable(): bool
    {
        return $this->isConfigured() && $this->settings->isEnabled($this->id());
    }

    public function start(Order $order): string
    {
        $paypalOrder = $this->send(fn (PendingRequest $http) => $http->post('v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => (string) $order->id,
                'custom_id' => (string) $order->id,
                'invoice_id' => $order->number,
                'description' => config('app.name')." order #{$order->number}",
                'amount' => [
                    'currency_code' => $order->currency,
                    'value' => number_format($order->total / 100, 2, '.', ''),
                ],
            ]],
            'payment_source' => [
                'paypal' => [
                    'experience_context' => [
                        'brand_name' => config('app.name'),
                        'user_action' => 'PAY_NOW',
                        // We already collected the shipping address.
                        'shipping_preference' => 'NO_SHIPPING',
                        'return_url' => route('payments.paypal.return', $order),
                        'cancel_url' => route('orders.show', $order),
                    ],
                ],
            ],
        ]));

        $approveUrl = collect($paypalOrder['links'] ?? [])->firstWhere('rel', 'payer-action')['href'] ?? null;

        if (! $approveUrl) {
            throw new PaymentException('PayPal did not return an approval link.');
        }

        $order->payments()->create([
            'gateway' => $this->id(),
            'reference' => $paypalOrder['id'],
            'amount' => $order->total,
            'currency' => $order->currency,
            'status' => Payment::STATUS_PENDING,
        ]);

        return $approveUrl;
    }

    /**
     * Captures an approved PayPal order.
     *
     * @return array{order_id: string, amount: int, currency: string}|null null when nothing was captured.
     */
    public function capture(Payment $payment): ?array
    {
        return $this->captureOrder((string) $payment->reference, "capture-{$payment->id}");
    }

    /**
     * A PayPal order for the admin's test payment (sandbox only), not linked to any shop order.
     *
     * @return array{id: string, approve_url: string}
     */
    public function createTestOrder(int $amount, string $currency, string $returnUrl, string $cancelUrl): array
    {
        $paypalOrder = $this->send(fn (PendingRequest $http) => $http->post('v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'custom_id' => self::TEST_PAYMENT_ID,
                'description' => config('app.name').' test payment',
                'amount' => ['currency_code' => strtoupper($currency), 'value' => number_format($amount / 100, 2, '.', '')],
            ]],
            'payment_source' => [
                'paypal' => [
                    'experience_context' => [
                        'brand_name' => config('app.name'),
                        'user_action' => 'PAY_NOW',
                        'shipping_preference' => 'NO_SHIPPING',
                        'return_url' => $returnUrl,
                        'cancel_url' => $cancelUrl,
                    ],
                ],
            ],
        ]));

        $approveUrl = collect($paypalOrder['links'] ?? [])->firstWhere('rel', 'payer-action')['href'] ?? null;

        if (! $approveUrl || blank($paypalOrder['id'] ?? null)) {
            throw new PaymentException('PayPal did not return an approval link.');
        }

        return ['id' => (string) $paypalOrder['id'], 'approve_url' => $approveUrl];
    }

    /**
     * Captures an approved PayPal order by its PayPal ID.
     *
     * @return array{order_id: string, amount: int, currency: string}|null null when nothing was captured.
     */
    public function captureOrder(string $paypalOrderId, string $requestId): ?array
    {
        $path = 'v2/checkout/orders/'.rawurlencode($paypalOrderId);

        try {
            $result = $this->send(fn (PendingRequest $http) => $http
                // Lets PayPal recognise a retried capture instead of charging twice.
                ->withHeaders(['PayPal-Request-Id' => $requestId])
                ->withBody('{}', 'application/json')
                ->post("{$path}/capture"));
        } catch (PaymentException) {
            // E.g. ORDER_ALREADY_CAPTURED after a page refresh: read the current state instead.
            $result = $this->send(fn (PendingRequest $http) => $http->get($path));
        }

        $unit = $result['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? null;

        if (($result['status'] ?? null) !== 'COMPLETED' || ($capture['status'] ?? null) !== 'COMPLETED') {
            return null;
        }

        return [
            'order_id' => (string) ($capture['custom_id'] ?? $unit['custom_id'] ?? ''),
            'amount' => Money::toCents($capture['amount']['value']),
            'currency' => $capture['amount']['currency_code'],
        ];
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     */
    private function send(callable $request): array
    {
        try {
            $http = Http::baseUrl($this->baseUrl())
                ->withToken($this->accessToken())
                ->acceptJson()
                ->asJson()
                ->timeout(20);

            return $request($http)->throw()->json();
        } catch (ConnectionException|RequestException $e) {
            throw new PaymentException('PayPal request failed: '.$e->getMessage(), previous: $e);
        }
    }

    private function accessToken(): string
    {
        $cacheKey = $this->tokenCacheKey();

        if ($token = Cache::get($cacheKey)) {
            return $token;
        }

        return $this->requestAccessToken()['access_token'];
    }

    /**
     * Asks PayPal for a new access token, bypassing the cache (connection test).
     *
     * @return array<string, mixed> PayPal's token response (access_token, app_id, expires_in, scope)
     *
     * @throws PaymentException
     */
    public function requestAccessToken(): array
    {
        try {
            $response = Http::baseUrl($this->baseUrl())
                ->withBasicAuth((string) config('payments.paypal.client_id'), (string) config('payments.paypal.client_secret'))
                ->asForm()
                ->timeout(20)
                ->post('v1/oauth2/token', ['grant_type' => 'client_credentials'])
                ->throw()
                ->json();
        } catch (ConnectionException|RequestException $e) {
            throw new PaymentException('PayPal request failed: '.$e->getMessage(), previous: $e);
        }

        if (blank($response['access_token'] ?? null)) {
            throw new PaymentException('PayPal did not return an access token.');
        }

        Cache::put($this->tokenCacheKey(), $response['access_token'], max(60, (int) ($response['expires_in'] ?? 3600) - 300));

        return $response;
    }

    private function tokenCacheKey(): string
    {
        // Keys or mode changed in the admin: a new token is fetched.
        return 'paypal.access-token.'.md5(config('payments.paypal.client_id').config('payments.paypal.client_secret').config('payments.paypal.mode'));
    }

    private function baseUrl(): string
    {
        return config('payments.paypal.mode') === 'live'
            ? 'https://api-m.paypal.com/'
            : 'https://api-m.sandbox.paypal.com/';
    }
}
