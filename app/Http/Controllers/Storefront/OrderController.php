<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\StartsPayments;
use App\Models\Order;
use App\Payments\PaymentGatewayManager;
use App\Support\Analytics;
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

        if ($order->paid_at !== null) {
            app(Analytics::class)->purchase($order);
        }

        return view('orders.show', [
            'order' => $order,
            'gateways' => $order->acceptsOnlinePayment() ? $gateways->available() : [],
        ]);
    }

    public function pay(Request $request, Order $order, PaymentGatewayManager $gateways): RedirectResponse
    {
        if ($order->collectsByBankTransfer()) {
            return redirect()->route('orders.show', $order)->withErrors(['payment' => 'This order is paid by bank transfer. Please use the bank details below.']);
        }

        if (! $order->acceptsOnlinePayment()) {
            return redirect()->route('orders.show', $order)->withErrors(['payment' => 'This order can no longer be paid.']);
        }

        $validated = $request->validate([
            'payment_method' => ['required', Rule::in(array_keys($gateways->available()))],
        ]);

        return $this->redirectToGateway($order, $gateways->get($validated['payment_method']));
    }
}
