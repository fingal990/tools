@props(['current'])

<ol class="flex items-center gap-3 text-sm">
    @foreach (['address' => '1. Shipping address', 'review' => '2. Shipping & payment'] as $step => $label)
        <li @class(['font-semibold text-indigo-600' => $current === $step, 'text-gray-500' => $current !== $step])>{{ $label }}</li>
        @if (! $loop->last)
            <li aria-hidden="true" class="text-gray-300">→</li>
        @endif
    @endforeach
</ol>
