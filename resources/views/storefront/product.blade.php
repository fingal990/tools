<x-layouts.storefront
    :title="$product->localized('meta_title') ?: $product->localized('name')"
    :description="$product->localized('meta_description') ?: $product->localized('short_description')"
    :keywords="$product->localized('meta_keywords')"
    :image="$product->imageUrl()"
    type="product"
>
    <x-slot:head>
        <script type="application/ld+json">@json($jsonLd)</script>
    </x-slot:head>

    <div class="mx-auto max-w-7xl px-4 py-8">
        <x-breadcrumbs :items="$breadcrumbs" :current="$product->localized('name')" />

        <div class="mt-6 grid gap-10 rounded-3xl border border-slate-200/80 bg-white p-6 shadow-sm lg:grid-cols-2 lg:p-8">
            <div>
                @php($images = $product->imageUrls())

                <div class="aspect-square overflow-hidden rounded-2xl bg-slate-100">
                    @if ($images !== [])
                        <img src="{{ $images[0] }}" alt="{{ $product->imageAlt(0) }}" fetchpriority="high" class="h-full w-full object-cover">
                    @else
                        <div class="flex h-full items-center justify-center text-slate-400">{{ __('No image') }}</div>
                    @endif
                </div>

                @if (count($images) > 1)
                    <ul class="mt-4 grid grid-cols-5 gap-3">
                        @foreach ($images as $index => $url)
                            <li>
                                <a href="{{ $url }}" target="_blank" rel="noopener" class="block aspect-square overflow-hidden rounded-xl border border-slate-200 bg-slate-100 transition hover:border-sky-400">
                                    <img src="{{ $url }}" alt="{{ $product->imageAlt($index) }}" loading="lazy" class="h-full w-full object-cover">
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div>
                @if ($brand = $product->shownBrand())
                    <p class="text-xs font-bold uppercase tracking-wider text-sky-600">{{ $brand->localized('name') }}</p>
                @endif

                <h1 class="mt-1.5 text-3xl font-extrabold tracking-tight text-slate-900">{{ $product->localized('name') }}</h1>

                @if ($product->rating_count > 0)
                    <a href="#reviews" class="mt-2 inline-block text-sm">
                        <x-stars :rating="$product->rating_avg" :count="$product->rating_count" />
                    </a>
                @endif

                <p class="mt-4 text-2xl font-extrabold text-slate-900">
                    <x-price :cents="$product->currentPrice()" :was="$product->wasPrice()" />
                </p>
                @if ($displayCurrency = app(\App\Support\Currencies::class)->selected())
                    <p class="mt-1 text-xs text-slate-500">Approximate price in {{ $displayCurrency }}. You pay in {{ config('shop.currency') }}.</p>
                @endif

                @if ($tierTable = $product->tierTable())
                    <div class="mt-4 overflow-hidden rounded-xl border border-slate-200" id="volume-pricing">
                        <table class="w-full text-sm">
                            <caption class="bg-slate-50 px-4 py-2 text-left text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Volume pricing') }}</caption>
                            <thead class="sr-only"><tr><th scope="col">{{ __('Quantity') }}</th><th scope="col">{{ __('Unit price') }}</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($tierTable as $tier)
                                    <tr>
                                        <td class="px-4 py-2 text-slate-600">{{ $tier['to'] === null ? number_format($tier['from']).'+' : ($tier['from'] === $tier['to'] ? number_format($tier['from']) : number_format($tier['from']).' – '.number_format($tier['to'])) }} pcs</td>
                                        <td class="px-4 py-2 text-right font-bold text-slate-900"><x-price :cents="$tier['price']" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($product->saleIsActive())
                    <p class="mt-2 inline-block rounded-lg bg-rose-50 px-2.5 py-1 text-xs font-bold text-rose-700">
                        -{{ $product->sale_percent }}% {{ __('Sale') }}{{ $product->sale_ends_at ? ' · '.$product->sale_ends_at->format('Y-m-d') : '' }}
                    </p>
                @endif

                @if ($product->localized('short_description'))
                    <p class="mt-4 text-sm leading-relaxed text-slate-600">{{ $product->localized('short_description') }}</p>
                @endif

                <x-flash class="mt-6" />

                <form method="post" action="{{ route('cart.items.store') }}" class="mt-8 space-y-4">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}">

                    @if ($product->hasVariants())
                        <div>
                            <label for="variant" class="block text-xs font-bold uppercase tracking-wider text-slate-600">Option</label>
                            <select id="variant" name="variant_id" required class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm focus:border-sky-500 focus:bg-white focus:outline-none">
                                @foreach ($product->variants as $variant)
                                    <option value="{{ $variant->id }}" @disabled(! $product->variantAvailable($variant)) @selected((int) old('variant_id') === $variant->id)>
                                        {{ $variant->localized('name') }} — {{ $variant->formattedPrice() }}{{ $product->variantAvailable($variant) ? '' : ' ('.__('Out of stock').')' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div>
                        <label for="quantity" class="block text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Quantity') }}</label>
                        <input id="quantity" type="number" name="quantity" value="{{ old('quantity', 1) }}" min="1" max="{{ \App\Services\CartService::maxLineQuantity() }}" class="mt-1.5 w-24 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm focus:border-sky-500 focus:bg-white focus:outline-none">
                    </div>

                    @if ($errors->any())
                        <p role="alert" class="text-sm text-rose-600">{{ $errors->first() }}</p>
                    @endif

                    <p class="text-xs font-semibold {{ $product->inStock() ? 'text-emerald-600' : 'text-rose-600' }}">
                        @if ($product->tracksStock())
                            {{ $product->inStock() ? __('In stock') : __('Out of stock') }}
                        @else
                            {{ __('Made to order') }}@if ($product->lead_time) · <span class="font-normal text-slate-600">{{ $product->lead_time }}</span>@endif
                        @endif
                    </p>

                    <button
                        type="submit"
                        @disabled(! $product->inStock())
                        class="w-full rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-sky-500/25 transition hover:from-sky-400 hover:to-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ __('Add to cart') }}
                    </button>
                    @if (session('status'))
                        <a href="{{ route('cart.index') }}" class="block text-center text-sm font-semibold text-sky-600 hover:underline">{{ __('Cart') }} →</a>
                    @endif
                    <x-policy-links class="justify-center" />
                </form>

                {{-- 询盘：打开弹窗；没有 JavaScript 时跳到页面底部的询盘表单 --}}
                <a href="#product-inquiry" x-data @click.prevent="$dispatch('open-inquiry')"
                   class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl bg-slate-900 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-slate-900/10 transition hover:bg-slate-800">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/></svg>
                    {{ __('Inquiry Now') }}
                </a>

                @auth('web')
                    <form method="post" action="{{ route('wishlist.toggle', $product) }}" class="mt-4">
                        @csrf
                        <button type="submit" class="text-sm font-medium {{ $inWishlist ? 'text-rose-600' : 'text-slate-600 hover:text-rose-600' }}" aria-pressed="{{ $inWishlist ? 'true' : 'false' }}">
                            {{ $inWishlist ? '♥ '.__('Saved in wishlist') : '♡ '.__('Save to wishlist') }}
                        </button>
                    </form>
                @else
                    <a href="{{ route('wishlist.sign-in', $product) }}" class="mt-4 inline-block text-sm font-medium text-slate-600 hover:text-rose-600">♡ {{ __('Save to wishlist') }}</a>
                @endauth

                @php($included = $product->quoteComponents->where('price_mode', \App\Enums\PriceMode::Included))
                @if ($included->isNotEmpty())
                    <div class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50/60 p-4" id="included">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-emerald-800">{{ __("What's included in the price") }}</h2>
                        <ul class="mt-2 space-y-1 text-sm text-emerald-900">
                            @foreach ($included as $component)
                                <li class="flex justify-between gap-3">
                                    <span>✓ {{ $component->localized('name') }}</span>
                                    <span class="text-xs text-emerald-700">{{ $component->ruleLabel() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @php($inCompare = app(\App\Support\CompareList::class)->has($product))
                <form method="post" action="{{ route('compare.toggle', $product) }}" class="mt-2">
                    @csrf
                    <button type="submit" class="text-sm font-medium {{ $inCompare ? 'text-sky-600' : 'text-slate-600 hover:text-sky-600' }}" aria-pressed="{{ $inCompare ? 'true' : 'false' }}">
                        {{ $inCompare ? '✓ '.__('Added to compare') : '⇄ '.__('Add to compare') }}
                    </button>
                </form>

                @if ($product->spec?->isCabinet())
                    <a href="{{ route('quote.create', ['product' => $product->slug]) }}" class="mt-6 flex items-center justify-center gap-2 rounded-xl border-2 border-sky-500 px-6 py-3 text-sm font-bold text-sky-700 transition hover:bg-sky-50">
                        {{ __('Get a quote for your screen size') }} →
                    </a>
                @endif

                @if ($product->sku)
                    <p class="mt-6 font-mono text-xs text-slate-400">{{ __('SKU') }}: {{ $product->sku }}</p>
                @endif
            </div>
        </div>

        @if ($specRows = $product->specRows())
            <section id="specifications" class="mt-10 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm lg:p-8">
                <h2 class="text-xl font-bold text-slate-900">{{ __('Specifications') }}</h2>
                <div class="mt-4 overflow-hidden rounded-xl border border-slate-200">
                    <table class="w-full text-left text-sm">
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($specRows as $row)
                                <tr class="odd:bg-slate-50/60">
                                    <th scope="row" class="w-2/5 px-4 py-2.5 font-semibold text-slate-600">{{ $row['label'] }}</th>
                                    <td class="px-4 py-2.5 text-slate-900">{{ $row['value'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($product->spec?->note)
                    <p class="mt-3 text-xs leading-relaxed text-slate-500"><strong>{{ __('Note') }}:</strong> {{ $product->spec->note }}</p>
                @endif
            </section>
        @endif

        @if ($description !== '')
            <section class="mt-10 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm lg:p-8">
                <h2 class="text-xl font-bold text-slate-900">{{ __('Description') }}</h2>
                <div class="mt-4 max-w-none space-y-4 text-slate-700 [&_a]:text-sky-600 [&_a]:underline [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6">{!! $description !!}</div>
            </section>
        @endif

        @include('storefront.partials.product-inquiry', ['product' => $product])
        @include('storefront.partials.product-inquiry-modal', ['product' => $product])

        <section id="reviews" class="mt-10 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm lg:p-8">
            <h2 class="text-xl font-bold text-slate-900">{{ __('Customer Reviews') }}</h2>

            @if ($product->rating_count > 0)
                <p class="mt-2 text-sm text-slate-600">
                    <x-stars :rating="$product->rating_avg" />
                    <span class="ml-1 font-semibold">{{ number_format($product->rating_avg, 1) }} / 5.0</span>
                </p>
            @endif

            @if (session('review_status'))
                <p role="status" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('review_status') }}</p>
            @endif

            @if ($reviews->isEmpty())
                <p class="mt-4 text-sm text-slate-500">{{ __('No reviews yet.') }}</p>
            @else
                <ul class="mt-6 divide-y divide-slate-100">
                    @foreach ($reviews as $review)
                        <li class="py-5">
                            <x-stars :rating="$review->rating" class="text-sm" />
                            @if ($review->title)
                                <p class="mt-1 font-semibold text-slate-900">{{ $review->title }}</p>
                            @endif
                            <p class="mt-1 whitespace-pre-line text-sm text-slate-700">{{ $review->body }}</p>
                            <p class="mt-2 text-xs text-slate-400">
                                {{ $review->author_name }} · {{ $review->created_at->format('Y-m-d') }}
                                @if ($review->is_verified_purchase)
                                    · <span class="font-semibold text-emerald-600">Verified</span>
                                @endif
                            </p>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4">{{ $reviews->fragment('reviews')->links() }}</div>
            @endif

            <div class="mt-8 max-w-xl rounded-2xl border border-slate-200 bg-slate-50/70 p-5">
                @auth('web')
                    <h3 class="font-bold text-slate-900">{{ __('Write a review') }}</h3>
                    <form method="post" action="{{ route('reviews.store', $product) }}" class="mt-4 space-y-4">
                        @csrf
                        <fieldset>
                            <legend class="text-sm font-medium text-slate-700">{{ __('Rating') }}</legend>
                            <div class="mt-1 flex gap-4 text-sm">
                                @foreach (range(5, 1) as $stars)
                                    <label class="flex items-center gap-1">
                                        <input type="radio" name="rating" value="{{ $stars }}" required @checked((int) old('rating', $ownReview?->rating) === $stars)>
                                        {{ $stars }} ★
                                    </label>
                                @endforeach
                            </div>
                            @error('rating', 'review')
                                <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                            @enderror
                        </fieldset>
                        <x-form.input name="title" label="Title" bag="review" :value="$ownReview?->title" maxlength="120" />
                        <div>
                            <label for="body" class="block text-sm font-medium text-slate-700">{{ __('Comment') }}</label>
                            <textarea id="body" name="body" rows="4" required minlength="10" maxlength="2000" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">{{ old('body', $ownReview?->body) }}</textarea>
                            @error('body', 'review')
                                <p class="mt-1 text-sm text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <x-form.button>{{ __('Submit review') }}</x-form.button>
                    </form>
                @else
                    <p class="text-sm text-slate-600">
                        <a href="{{ route('login') }}" class="font-semibold text-sky-600 hover:underline">{{ __('Sign in') }}</a>
                    </p>
                @endauth
            </div>
        </section>

        @if ($related->isNotEmpty())
            <section class="mt-14">
                <h2 class="mb-6 text-2xl font-extrabold tracking-tight text-slate-900">{{ __('Related products') }}</h2>
                <x-product-grid :products="$related" />
            </section>
        @endif

        @if ($recent->isNotEmpty())
            <section class="mt-14">
                <h2 class="mb-6 text-2xl font-extrabold tracking-tight text-slate-900">{{ __('Recently viewed') }}</h2>
                <x-product-grid :products="$recent" />
            </section>
        @endif
    </div>
</x-layouts.storefront>
