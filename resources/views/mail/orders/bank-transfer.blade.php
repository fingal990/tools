<x-mail::message>
# Thank you for your order!

Hi {{ $order->shipping_address['first_name'] ?? 'there' }}, we have reserved the items of order **#{{ $order->number }}** for you. Please transfer the amount below to our bank account by **{{ $order->expires_at?->format('M j, Y') }}**. After that the order is canceled.

<x-mail::panel>
**Amount:** {{ \App\Support\Money::format($order->total) }} ({{ $order->currency }})<br>
**Reference:** Order #{{ $order->number }}
</x-mail::panel>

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

Please write the order number in the transfer reference so we can match your payment. We will email you as soon as it arrives.

@include('mail.orders.partials.items')

<x-mail::button :url="route('orders.show', $order)">
View your order
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
