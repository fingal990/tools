<x-layouts.storefront :title="__('Compare products')" :noindex="true">
    <div class="mx-auto max-w-7xl px-4 py-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ __('Compare products') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('Compare up to :count products side by side.', ['count' => \App\Support\CompareList::LIMIT]) }}</p>
            </div>
            @if ($products->isNotEmpty())
                <form method="post" action="{{ route('compare.clear') }}">
                    @csrf
                    @method('delete')
                    <button type="submit" class="text-sm font-semibold text-slate-500 hover:text-rose-600">{{ __('Clear all') }}</button>
                </form>
            @endif
        </div>

        @if ($products->isEmpty())
            <div class="mt-10 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
                <p class="text-slate-600">{{ __('No products to compare yet.') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('Use the “+ Compare” button on a product to add it here.') }}</p>
                <a href="{{ route('home') }}" class="mt-5 inline-block rounded-xl bg-slate-900 px-5 py-2 text-sm font-bold text-white">{{ __('Continue shopping') }}</a>
            </div>
        @else
            <div class="mt-8 overflow-x-auto rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                <table class="w-full min-w-[640px] table-fixed text-sm">
                    <thead>
                        <tr class="align-top">
                            <th scope="col" class="w-44 bg-slate-50 px-4 py-4 text-left text-xs font-bold uppercase tracking-wider text-slate-500">{{ __('Product') }}</th>
                            @foreach ($products as $product)
                                <th scope="col" class="border-l border-slate-100 px-4 py-4 text-left font-normal">
                                    <a href="{{ route('products.show', $product) }}" class="block">
                                        <span class="block aspect-square overflow-hidden rounded-xl bg-slate-100">
                                            @if ($product->imageUrl())
                                                <img src="{{ $product->imageUrl() }}" alt="{{ $product->imageAlt(0) }}" class="h-full w-full object-cover" loading="lazy">
                                            @endif
                                        </span>
                                        <span class="mt-3 block font-semibold text-slate-900 hover:text-sky-600">{{ $product->localized('name') }}</span>
                                    </a>
                                    <form method="post" action="{{ route('compare.toggle', $product) }}" class="mt-2">
                                        @csrf
                                        <button type="submit" class="text-xs font-semibold text-slate-400 hover:text-rose-600">{{ __('Remove') }}</button>
                                    </form>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr>
                            <th scope="row" class="bg-slate-50 px-4 py-2.5 text-left font-semibold text-slate-600">{{ __('Price') }}</th>
                            @foreach ($products as $product)
                                <td class="border-l border-slate-100 px-4 py-2.5 font-bold text-slate-900"><x-price :cents="$product->currentPrice()" :was="$product->wasPrice()" /></td>
                            @endforeach
                        </tr>
                        <tr>
                            <th scope="row" class="bg-slate-50 px-4 py-2.5 text-left font-semibold text-slate-600">{{ __('Availability') }}</th>
                            @foreach ($products as $product)
                                <td class="border-l border-slate-100 px-4 py-2.5 text-slate-700">{{ $product->availabilityLabel() }}</td>
                            @endforeach
                        </tr>
                        @foreach ($rows as $label => $values)
                            <tr>
                                <th scope="row" class="bg-slate-50 px-4 py-2.5 text-left font-semibold text-slate-600">{{ $label }}</th>
                                @foreach ($products as $product)
                                    <td class="border-l border-slate-100 px-4 py-2.5 text-slate-700">{{ $values[$product->id] ?? '–' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        <tr>
                            <th scope="row" class="bg-slate-50 px-4 py-3"><span class="sr-only">{{ __('Actions') }}</span></th>
                            @foreach ($products as $product)
                                <td class="border-l border-slate-100 px-4 py-3">
                                    @if ($product->hasVariants() || ! $product->inStock())
                                        <a href="{{ route('products.show', $product) }}" class="inline-block rounded-xl border border-slate-300 px-4 py-2 text-xs font-bold text-slate-700 hover:border-sky-400">{{ __('View options') }}</a>
                                    @else
                                        <form method="post" action="{{ route('cart.items.store') }}">
                                            @csrf
                                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                                            <input type="hidden" name="quantity" value="1">
                                            <button type="submit" class="rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-4 py-2 text-xs font-bold text-white">{{ __('Add to cart') }}</button>
                                        </form>
                                    @endif
                                    @if ($product->spec?->isCabinet())
                                        <a href="{{ route('quote.create', ['product' => $product->slug]) }}" class="mt-2 inline-block text-xs font-semibold text-sky-600 hover:underline">{{ __('Get a quote') }} →</a>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-layouts.storefront>
