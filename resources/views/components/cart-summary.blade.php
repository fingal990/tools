@props(['cart'])

<ul class="divide-y divide-gray-200 text-sm">
    @foreach ($cart->items as $item)
        <li class="flex justify-between gap-4 py-3">
            <span>
                {{ $item->product->name }}
                @if ($item->variant)
                    <span class="text-gray-500">({{ $item->variant->name }})</span>
                @endif
                <span class="text-gray-500">× {{ $item->quantity }}</span>
            </span>
            <span class="shrink-0">{{ \App\Support\Money::format($item->lineTotal()) }}</span>
        </li>
    @endforeach
</ul>
