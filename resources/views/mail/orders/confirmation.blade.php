<x-mail::message>
# Thank you for your order!

Hi {{ $order->shipping_address['first_name'] ?? 'there' }}, we have received your payment for order **#{{ $order->number }}**. We will email you again when it ships.

@include('mail.orders.partials.items')

**Shipping to**<br>
{!! collect($order->shippingAddressLines())->map(fn ($line) => e($line))->implode('<br>') !!}

<x-mail::button :url="route('orders.show', $order)">
View your order
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
