@props(['product'])

<a href="{{ route('products.show', $product) }}" class="group flex flex-col rounded-2xl border border-slate-200/80 bg-white p-3 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-lg hover:shadow-sky-500/10">
    <div class="relative aspect-square overflow-hidden rounded-xl bg-slate-100">
        @if ($product->imageUrl())
            <img
                src="{{ $product->imageUrl() }}"
                alt="{{ $product->localized('name') }}"
                loading="lazy"
                class="h-full w-full object-cover transition duration-300 group-hover:scale-105"
            >
        @else
            <div class="flex h-full items-center justify-center text-xs font-medium text-slate-400">{{ __('No image') }}</div>
        @endif

        <div class="absolute left-2.5 top-2.5 flex flex-wrap gap-1.5">
            @if ($product->isOnSale())
                <span class="rounded-md bg-rose-500 px-2 py-0.5 text-[10px] font-bold text-white shadow-sm">{{ __('Sale') }}</span>
            @endif
            @if ($product->is_featured)
                <span class="rounded-md bg-slate-900/85 px-2 py-0.5 text-[10px] font-bold text-sky-300 backdrop-blur-sm">{{ __('Featured') }}</span>
            @endif
        </div>
    </div>

    <div class="mt-3 flex flex-1 flex-col">
        <h3 class="line-clamp-2 text-sm font-semibold text-slate-900 transition group-hover:text-sky-600">
            {{ $product->localized('name') }}
        </h3>

        @if ($product->rating_count > 0)
            <x-stars :rating="$product->rating_avg" :count="$product->rating_count" class="mt-1.5 text-xs" />
        @endif

        <div class="mt-auto pt-2 flex items-center justify-between">
            <p class="text-sm font-bold text-slate-900">
                <x-price :cents="$product->currentPrice()" :was="$product->wasPrice()" />
            </p>
            @unless ($product->inStock())
                <span class="rounded-md bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-600">{{ __('Out of stock') }}</span>
            @endunless
        </div>
    </div>
</a>
