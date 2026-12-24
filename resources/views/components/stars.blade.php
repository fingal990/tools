@props(['rating', 'count' => null])

@php($rounded = (int) round((float) $rating))

<span {{ $attributes->class('inline-flex items-center gap-1') }}>
    <span class="text-amber-500" aria-hidden="true">{{ str_repeat('★', $rounded) }}<span class="text-gray-300">{{ str_repeat('★', 5 - $rounded) }}</span></span>
    <span class="sr-only">Rated {{ number_format((float) $rating, 1) }} out of 5</span>
    @if ($count !== null)
        <span class="text-gray-500">({{ $count }})</span>
    @endif
</span>
