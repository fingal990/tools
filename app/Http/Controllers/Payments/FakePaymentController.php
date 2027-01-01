<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Payments\FakeGateway;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class FakePaymentController extends Controller
{
    public function show(Order $order, FakeGateway $gateway): View
    {
        abort_unless($gateway->isAvailable() && $order->acceptsOnlinePayment(), 404);

        return view('payments.fake', ['order' => $order]);
    }

    public function complete(Order $order, FakeGateway $gateway, OrderService $orders): RedirectResponse
    {
        abort_unless($gateway->isAvailable() && $order->acceptsOnlinePayment(), 404);

        $orders->markPaid($order, 'fake', 'test-'.Str::random(12), $order->total, $order->currency);

        return redirect()->route('orders.show', $order);
    }
}
