<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Payments\PaymentException;
use App\Payments\PayPalGateway;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PayPalPaymentController extends Controller
{
    /**
     * Customer approved the payment on PayPal. Capturing it here is what
     * actually moves the money, and the capture result comes from PayPal's API.
     */
    public function return(Request $request, Order $order, PayPalGateway $paypal, OrderService $orders): RedirectResponse
    {
        $payment = $order->payments()
            ->where('gateway', 'paypal')
            ->where('reference', $request->string('token')->toString())
            ->first();

        if (! $payment || $order->paid_at !== null) {
            return redirect()->route('orders.show', $order);
        }

        // Nothing is captured for orders that can no longer be paid online (expired, canceled, paid by bank transfer).
        if (! $order->acceptsOnlinePayment()) {
            return redirect()->route('orders.show', $order)->withErrors(['payment' => 'This order can no longer be paid.']);
        }

        try {
            $capture = $paypal->capture($payment);
        } catch (PaymentException $e) {
            report($e);
            $capture = null;
        }

        if ($capture === null || $capture['order_id'] !== (string) $order->id) {
            return redirect()->route('orders.show', $order)->withErrors(['payment' => 'PayPal could not complete the payment. Please try again.']);
        }

        $orders->markPaid($order, 'paypal', $payment->reference, $capture['amount'], $capture['currency']);

        return redirect()->route('orders.show', $order);
    }
}
