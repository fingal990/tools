@props(['cents', 'was' => null])

{{-- Store-currency price, plus the approximate amount in the customer's chosen currency. --}}
<span {{ $attributes }}>
    <span class="font-semibold">{{ \App\Support\Money::format($cents) }}</span>
    @if ($was)
        <span class="ml-1 text-gray-400 line-through">{{ \App\Support\Money::format($was) }}</span>
    @endif
    @if ($approx = app(\App\Support\Currencies::class)->approximate($cents))
        <span class="ml-1 whitespace-nowrap text-[0.85em] font-normal text-gray-500">{{ $approx }}</span>
    @endif
</span>
