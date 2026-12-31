<?php

namespace App\Http\Controllers\Storefront\Concerns;

use App\Models\Order;
use App\Payments\PaymentException;
use App\Payments\PaymentGateway;
use Illuminate\Http\RedirectResponse;

trait StartsPayments
{
    /**
     * Sends the customer to the payment provider. Each attempt gives the
     * order a fresh payment window (and a new deadline gets its own payment reminder).
     */
    protected function redirectToGateway(Order $order, PaymentGateway $gateway): RedirectResponse
    {
        $order->update([
            'payment_method' => $gateway->id(),
            'expires_at' => now()->addMinutes(config('payments.pending_order_minutes')),
            'payment_reminder_sent_at' => null,
        ]);

        try {
            return redirect()->away($gateway->start($order));
        } catch (PaymentException $e) {
            report($e);

            return redirect()->route('orders.show', $order)->withErrors([
                'payment' => 'We could not connect to the payment provider. Please try again or choose another payment method.',
            ]);
        }
    }
}
