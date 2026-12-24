<x-layouts.storefront
    :title="$product->meta_title ?: $product->name"
    :description="$product->meta_description ?: $product->short_description"
    :image="$product->imageUrl()"
    type="product"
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
                        <span class="ml-2 text-lg text-gray-400 line-through">{{ \App\Support\Money::format($product->wasPrice()) }}</span>
                    @endif
                </p>

                @if ($product->saleIsActive())
                    <p class="mt-2 inline-block rounded bg-red-50 px-2 py-1 text-sm font-medium text-red-700">
                        {{ $product->sale_percent }}% off{{ $product->sale_ends_at ? ' until '.$product->sale_ends_at->format('M j') : '' }}
                    </p>
                @endif

                @if ($product->short_description)
                    <p class="mt-4 text-gray-600">{{ $product->short_description }}</p>
                @endif

                <x-flash class="mt-6" />

                <form method="post" action="{{ route('cart.items.store') }}" class="mt-8 space-y-4">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}">

                    @if ($product->hasVariants())
                        <div>
                            <label for="variant" class="block text-sm font-medium">Option</label>
                            <select id="variant" name="variant_id" required class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2">
                                @foreach ($product->variants as $variant)
                                    <option value="{{ $variant->id }}" @disabled($variant->quantity <= 0) @selected((int) old('variant_id') === $variant->id)>
                                        {{ $variant->name }} — {{ $variant->formattedPrice() }}{{ $variant->quantity <= 0 ? ' (out of stock)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div>
                        <label for="quantity" class="block text-sm font-medium">Quantity</label>
                        <input id="quantity" type="number" name="quantity" value="{{ old('quantity', 1) }}" min="1" max="{{ \App\Services\CartService::MAX_LINE_QUANTITY }}" class="mt-1 w-24 rounded-md border border-gray-300 px-3 py-2">
                    </div>

                    @if ($errors->any())
                        <p role="alert" class="text-sm text-red-600">{{ $errors->first() }}</p>
                    @endif

                    <p class="text-sm {{ $product->inStock() ? 'text-green-700' : 'text-red-600' }}">
                        {{ $product->inStock() ? 'In stock' : 'Out of stock' }}
                    </p>

                    <x-form.button class="w-full" :disabled="! $product->inStock()">Add to cart</x-form.button>
                    @if (session('status'))
                        <a href="{{ route('cart.index') }}" class="block text-center text-sm text-indigo-600 hover:underline">View cart</a>
                    @endif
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
