<x-mail::message>
# Deposit received

Hi {{ $order->shipping_address['first_name'] ?? 'there' }}, we have received your deposit for order **#{{ $order->number }}**. Your order is now in production.

<x-mail::panel>
**Received so far:** {{ \App\Support\Money::format($received) }} ({{ $order->currency }})<br>
**Balance due:** {{ \App\Support\Money::format($balanceDue) }} ({{ $order->currency }})<br>
**Reference:** Order #{{ $order->number }}
</x-mail::panel>

Please transfer the balance to the bank account below. We ship your order once the balance has arrived.

**Bank details**

<x-mail::table>
| | |
|:--|:--|
@foreach ($bankDetails as $row)
| {{ $row['label'] }} | {{ $row['value'] }} |
@endforeach
</x-mail::table>

@if ($instructions)
{{ $instructions }}

@endif
Please write the order number in the transfer reference so we can match your payment.

<x-mail::button :url="route('orders.show', $order)">
View your order
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
