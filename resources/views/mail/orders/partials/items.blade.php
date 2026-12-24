<x-mail::table>
| Item | Qty | Total |
|:-----|:---:|------:|
@foreach ($order->items as $item)
| {{ $item->name }}{{ $item->variant_name ? ' ('.$item->variant_name.')' : '' }} | {{ $item->quantity }} | {{ \App\Support\Money::format($item->line_total) }} |
@endforeach
| Subtotal | | {{ \App\Support\Money::format($order->subtotal) }} |
| Shipping ({{ $order->shipping_method_name }}) | | {{ \App\Support\Money::format($order->shipping_total) }} |
@if ($order->tax_total > 0)
| {{ $order->tax_name ?? 'Tax' }} | | {{ \App\Support\Money::format($order->tax_total) }} |
@endif
| **Total** | | **{{ \App\Support\Money::format($order->total) }}** |
</x-mail::table>
