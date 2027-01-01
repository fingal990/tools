<x-mail::message>
# Your order was canceled

Hi {{ $order->shipping_address['first_name'] ?? 'there' }}, we did not receive the payment for order **#{{ $order->number }}** in time, so the order has been canceled and the reserved items have been released.

If you have already paid, please reply to this email{{ $order->payment_method === 'bank_transfer' ? ' with your bank receipt' : '' }} and we will sort it out. You are welcome to place a new order at any time.

@include('mail.orders.partials.items')

<x-mail::button :url="route('orders.show', $order)">
View your order
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
