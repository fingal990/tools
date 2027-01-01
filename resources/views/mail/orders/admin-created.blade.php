<x-mail::message>
# Your order is ready for payment

Hi {{ $order->shipping_address['first_name'] ?? 'there' }}, we have prepared order **#{{ $order->number }}** for you with the prices we agreed.

<x-mail::panel>
@if ($order->depositDue() > 0)
**Deposit due now:** {{ \App\Support\Money::format($order->depositDue()) }} ({{ $order->currency }})<br>
**Balance, due before shipping:** {{ \App\Support\Money::format($order->total - $order->deposit_amount) }} ({{ $order->currency }})<br>
@else
**Amount due:** {{ \App\Support\Money::format($order->balanceDue()) }} ({{ $order->currency }})<br>
@endif
**Order total:** {{ \App\Support\Money::format($order->total) }} ({{ $order->currency }})<br>
**Reference:** Order #{{ $order->number }}
</x-mail::panel>

@if ($order->depositDue() > 0)
We start production when the deposit arrives and email you; the balance is due before we ship.
@endif

@if ($order->payment_terms)
**Payment terms:** {{ $order->payment_terms }}
@endif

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

@include('mail.orders.partials.items')

<x-mail::button :url="route('orders.show', $order)">
View your order
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
