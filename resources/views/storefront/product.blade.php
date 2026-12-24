<x-layouts.storefront
    :title="$product->meta_title ?: $product->name"
    :description="$product->meta_description ?: $product->short_description"
>
    <x-slot:head>
        <script type="application/ld+json">@json($jsonLd)</script>
    </x-slot:head>

    <div class="mx-auto max-w-7xl px-4 py-8">
        <x-breadcrumbs :items="$breadcrumbs" :current="$product->name" />

        <div class="mt-6 grid gap-10 lg:grid-cols-2">
            <div>
                @php($images = $product->imageUrls())

                <div class="aspect-square overflow-hidden rounded-lg bg-gray-100">
                    @if ($images !== [])
                        <img src="{{ $images[0] }}" alt="{{ $product->name }}" class="h-full w-full object-cover">
                    @else
                        <div class="flex h-full items-center justify-center text-gray-400">No image</div>
                    @endif
                </div>

                @if (count($images) > 1)
                    <ul class="mt-4 grid grid-cols-5 gap-3">
                        @foreach ($images as $index => $url)
                            <li>
                                <a href="{{ $url }}" target="_blank" rel="noopener" class="block aspect-square overflow-hidden rounded-md bg-gray-100">
                                    <img src="{{ $url }}" alt="{{ $product->name }} image {{ $index + 1 }}" loading="lazy" class="h-full w-full object-cover">
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div>
                @if ($product->brand)
                    <p class="text-sm uppercase tracking-wide text-gray-500">{{ $product->brand->name }}</p>
                @endif

                <h1 class="mt-1 text-3xl font-bold">{{ $product->name }}</h1>

                <p class="mt-4 text-2xl">
                    <span class="font-semibold">{{ $product->formattedPrice() }}</span>
                    @if ($product->isOnSale())
                        <span class="ml-2 text-lg text-gray-400 line-through">{{ \App\Support\Money::format($product->compare_at_price) }}</span>
                    @endif
                </p>

                @if ($product->short_description)
                    <p class="mt-4 text-gray-600">{{ $product->short_description }}</p>
                @endif

                <form class="mt-8 space-y-4" onsubmit="return false;">
                    @if ($product->hasVariants())
                        <div>
                            <label for="variant" class="block text-sm font-medium">Option</label>
                            <select id="variant" name="variant_id" class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2">
                                @foreach ($product->variants as $variant)
                                    <option value="{{ $variant->id }}" @disabled($variant->quantity <= 0)>
                                        {{ $variant->name }} — {{ $variant->formattedPrice() }}{{ $variant->quantity <= 0 ? ' (out of stock)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <p class="text-sm {{ $product->inStock() ? 'text-green-700' : 'text-red-600' }}">
                        {{ $product->inStock() ? 'In stock' : 'Out of stock' }}
                    </p>

                    {{-- The cart is added in milestone M2. --}}
                    <button type="submit" disabled class="w-full cursor-not-allowed rounded-md bg-gray-300 px-6 py-3 font-medium text-white">
                        Add to cart
                    </button>
                    <p class="text-xs text-gray-500">Online ordering opens soon.</p>
                </form>

                @if ($product->sku)
                    <p class="mt-6 text-sm text-gray-500">SKU: {{ $product->sku }}</p>
                @endif
            </div>
        </div>

        @if ($description !== '')
            <section class="mt-16">
                <h2 class="text-xl font-semibold">Description</h2>
                <div class="mt-4 max-w-none space-y-4 text-gray-700 [&_a]:text-indigo-600 [&_a]:underline [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6">{!! $description !!}</div>
            </section>
        @endif

        @if ($related->isNotEmpty())
            <section class="mt-16">
                <h2 class="mb-6 text-xl font-semibold">You may also like</h2>
                <x-product-grid :products="$related" />
            </section>
        @endif
    </div>
</x-layouts.storefront>
