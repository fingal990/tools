<x-mail::message>
# New paid order #{{ $order->number }}

{{ $order->email }} paid {{ \App\Support\Money::format($order->total) }} with {{ \App\Services\OrderService::gatewayName($order->payment_method) }}.

@include('mail.orders.partials.items')

**Ship to**<br>
{!! collect($order->shippingAddressLines())->map(fn ($line) => e($line))->implode('<br>') !!}

@if ($order->customer_note)
**Customer note:** {{ $order->customer_note }}
@endif

<x-mail::button :url="route('admin.orders.show', $order)">
Open in admin
</x-mail::button>
</x-mail::message>
