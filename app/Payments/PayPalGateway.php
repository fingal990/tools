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
    public function id(): string
    {
        return 'paypal';
    }

    public function label(): string
    {
        return 'PayPal';
    }

    public function isAvailable(): bool
    {
        return filled(config('payments.paypal.client_id')) && filled(config('payments.paypal.client_secret'));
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
        $path = 'v2/checkout/orders/'.rawurlencode($payment->reference);

        try {
            $result = $this->send(fn (PendingRequest $http) => $http
                // Lets PayPal recognise a retried capture instead of charging twice.
                ->withHeaders(['PayPal-Request-Id' => "capture-{$payment->id}"])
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
        $cacheKey = 'paypal.access-token.'.md5(config('payments.paypal.client_id').config('payments.paypal.mode'));

        if ($token = Cache::get($cacheKey)) {
            return $token;
        }

        $response = Http::baseUrl($this->baseUrl())
            ->withBasicAuth(config('payments.paypal.client_id'), config('payments.paypal.client_secret'))
            ->asForm()
            ->timeout(20)
            ->post('v1/oauth2/token', ['grant_type' => 'client_credentials'])
            ->throw()
            ->json();

        Cache::put($cacheKey, $response['access_token'], max(60, (int) ($response['expires_in'] ?? 3600) - 300));

        return $response['access_token'];
    }

    private function baseUrl(): string
    {
        return config('payments.paypal.mode') === 'live'
            ? 'https://api-m.paypal.com/'
            : 'https://api-m.sandbox.paypal.com/';
    }
}
