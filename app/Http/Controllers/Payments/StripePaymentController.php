<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Payments\PaymentException;
use App\Payments\StripeGateway;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class StripePaymentController extends Controller
{
    private const PAID_EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
    ];

    /**
     * Customer is back from Stripe. The session is fetched from Stripe's API
     * rather than trusting the browser.
     */
    public function return(Request $request, Order $order, StripeGateway $stripe, OrderService $orders): RedirectResponse
    {
        $sessionId = $request->string('session_id')->toString();

        $knownSession = $order->payments()->where('gateway', 'stripe')->where('reference', $sessionId)->exists();

        if ($sessionId === '' || ! $knownSession) {
            return redirect()->route('orders.show', $order);
        }

        try {
            $session = $stripe->retrieveSession($sessionId);
        } catch (PaymentException $e) {
            report($e);

            // The webhook will still mark the order as paid.
            return redirect()->route('orders.show', $order)
                ->with('status', 'We are confirming your payment. This page will show it shortly.');
        }

        $this->applySession($session, $orders, $order);

        return redirect()->route('orders.show', $order);
    }

    public function webhook(Request $request, StripeGateway $stripe, OrderService $orders): Response
    {
        $event = $stripe->verifyWebhook($request->getContent(), $request->header('Stripe-Signature'));

        if ($event === null) {
            return response('Invalid signature.', 400);
        }

        if (in_array($event['type'] ?? null, self::PAID_EVENTS, true)) {
            $session = $event['data']['object'] ?? [];
            $order = Order::query()->find($session['metadata']['order_id'] ?? null);

            if ($order) {
                $this->applySession($session, $orders, $order);
            } else {
                Log::warning('Stripe webhook for an unknown order.', ['session' => $session['id'] ?? null]);
            }
        }

        return response('OK');
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function applySession(array $session, OrderService $orders, Order $order): void
    {
        $belongsToOrder = (string) ($session['metadata']['order_id'] ?? '') === (string) $order->id;

        if (! $belongsToOrder || ($session['payment_status'] ?? null) !== 'paid') {
            return;
        }

        $orders->markPaid($order, 'stripe', $session['id'], (int) $session['amount_total'], $session['currency']);
    }
}
