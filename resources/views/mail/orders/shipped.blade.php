<x-mail::message>
# Your order is on its way

Good news! Order **#{{ $order->number }}** has shipped via {{ $order->shipping_method_name }}.

@if ($order->tracking_number)
Tracking number: **{{ $order->tracking_number }}**
@endif

@if ($order->tracking_url)
<x-mail::button :url="$order->tracking_url">
Track your package
</x-mail::button>
@endif

@include('mail.orders.partials.items')

<x-mail::button :url="route('orders.show', $order)" color="success">
View your order
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
