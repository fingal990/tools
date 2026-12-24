@props(['products'])

<div {{ $attributes->class('grid grid-cols-2 gap-x-6 gap-y-10 sm:grid-cols-3 lg:grid-cols-4') }}>
    @foreach ($products as $product)
        <x-product-card :product="$product" />
    @endforeach
</div>
