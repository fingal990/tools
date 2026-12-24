@props(['product'])

<a href="{{ route('products.show', $product) }}" class="group block">
    <div class="aspect-square overflow-hidden rounded-lg bg-gray-100">
        @if ($product->imageUrl())
            <img
                src="{{ $product->imageUrl() }}"
                alt="{{ $product->name }}"
                loading="lazy"
                class="h-full w-full object-cover transition group-hover:scale-105"
            >
        @else
            <div class="flex h-full items-center justify-center text-sm text-gray-400">No image</div>
        @endif
    </div>

    <h3 class="mt-3 text-sm font-medium group-hover:text-indigo-600">{{ $product->name }}</h3>

    @if ($product->rating_count > 0)
        <x-stars :rating="$product->rating_avg" :count="$product->rating_count" class="mt-1 text-xs" />
    @endif

    <p class="mt-1 text-sm">
        <span class="font-semibold">{{ $product->formattedPrice() }}</span>
        @if ($product->isOnSale())
            <span class="ml-1 text-gray-400 line-through">{{ \App\Support\Money::format($product->wasPrice()) }}</span>
        @endif
    </p>

    @unless ($product->inStock())
        <p class="mt-1 text-xs text-red-600">Out of stock</p>
    @endunless
</a>
