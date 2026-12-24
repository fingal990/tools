<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\StartsPayments;
use App\Models\Order;
use App\Payments\PaymentGatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Order status page. The URL contains the order's secret token,
 * so guests can open it from their confirmation email.
 */
class OrderController extends Controller
{
    use StartsPayments;

    public function show(Order $order, PaymentGatewayManager $gateways): View
    {
        $order->load('items');

        return view('orders.show', [
            'order' => $order,
            'gateways' => $order->isAwaitingPayment() ? $gateways->available() : [],
        ]);
    }

    public function pay(Request $request, Order $order, PaymentGatewayManager $gateways): RedirectResponse
    {
        if (! $order->isAwaitingPayment()) {
            return redirect()->route('orders.show', $order)->withErrors(['payment' => 'This order can no longer be paid.']);
        }

        $validated = $request->validate([
            'payment_method' => ['required', Rule::in(array_keys($gateways->available()))],
        ]);

        return $this->redirectToGateway($order, $gateways->get($validated['payment_method']));
    }
}
