<x-mail::message>
# Payment reminder

Hi {{ $order->shipping_address['first_name'] ?? 'there' }}, we have not received your bank transfer for order **#{{ $order->number }}** yet. Please transfer the amount below by **{{ $order->expires_at?->format('M j, Y g:i A') }} ({{ $order->expires_at?->timezoneName }})**. If the payment has not arrived by then, the order is canceled and the reserved items are released.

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
Already sent the payment? Reply to this email with your bank receipt so we can match it to your order.

<x-mail::button :url="route('orders.show', $order)">
View your order
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
