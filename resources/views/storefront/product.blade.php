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

                @if ($product->rating_count > 0)
                    <a href="#reviews" class="mt-2 inline-block text-sm">
                        <x-stars :rating="$product->rating_avg" :count="$product->rating_count" />
                    </a>
                @endif

                <p class="mt-4 text-2xl">
                    <x-price :cents="$product->currentPrice()" :was="$product->wasPrice()" />
                </p>
                @if ($displayCurrency = app(\App\Support\Currencies::class)->selected())
                    <p class="mt-1 text-xs text-gray-500">Approximate price in {{ $displayCurrency }}. You pay in {{ config('shop.currency') }}; your bank converts the amount.</p>
                @endif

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

                @auth('web')
                    <form method="post" action="{{ route('wishlist.toggle', $product) }}" class="mt-4">
                        @csrf
                        <button type="submit" class="text-sm font-medium {{ $inWishlist ? 'text-rose-600' : 'text-gray-700 hover:text-rose-600' }}" aria-pressed="{{ $inWishlist ? 'true' : 'false' }}">
                            {{ $inWishlist ? '♥ Saved to your wishlist' : '♡ Save to wishlist' }}
                        </button>
                    </form>
                @else
                    <a href="{{ route('wishlist.sign-in', $product) }}" class="mt-4 inline-block text-sm font-medium text-gray-700 hover:text-rose-600">♡ Save to wishlist</a>
                @endauth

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

        <section id="reviews" class="mt-16">
            <h2 class="text-xl font-semibold">Customer reviews</h2>

            @if ($product->rating_count > 0)
                <p class="mt-2 text-sm">
                    <x-stars :rating="$product->rating_avg" />
                    <span class="ml-1">{{ number_format($product->rating_avg, 1) }} out of 5, based on {{ $product->rating_count }} {{ Str::plural('review', $product->rating_count) }}</span>
                </p>
            @endif

            @if (session('review_status'))
                <p role="status" class="mt-4 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('review_status') }}</p>
            @endif

            @if ($reviews->isEmpty())
                <p class="mt-4 text-sm text-gray-600">No reviews yet.</p>
            @else
                <ul class="mt-6 divide-y divide-gray-200">
                    @foreach ($reviews as $review)
                        <li class="py-5">
                            <x-stars :rating="$review->rating" class="text-sm" />
                            @if ($review->title)
                                <p class="mt-1 font-medium">{{ $review->title }}</p>
                            @endif
                            <p class="mt-1 whitespace-pre-line text-sm text-gray-700">{{ $review->body }}</p>
                            <p class="mt-2 text-xs text-gray-500">
                                {{ $review->author_name }} · {{ $review->created_at->format('M j, Y') }}
                                @if ($review->is_verified_purchase)
                                    · <span class="font-medium text-green-700">Verified purchase</span>
                                @endif
                            </p>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4">{{ $reviews->fragment('reviews')->links() }}</div>
            @endif

            <div class="mt-8 max-w-xl rounded-lg border border-gray-200 p-5">
                @auth('web')
                    <h3 class="font-semibold">{{ $ownReview ? 'Edit your review' : 'Write a review' }}</h3>
                    @if ($ownReview && $ownReview->status !== \App\Enums\ReviewStatus::Approved)
                        <p class="mt-1 text-xs text-gray-500">Your review is {{ Str::lower($ownReview->status->getLabel()) }}.</p>
                    @endif
                    <form method="post" action="{{ route('reviews.store', $product) }}" class="mt-4 space-y-4">
                        @csrf
                        <fieldset>
                            <legend class="text-sm font-medium">Rating</legend>
                            <div class="mt-1 flex gap-4 text-sm">
                                @foreach (range(5, 1) as $stars)
                                    <label class="flex items-center gap-1">
                                        <input type="radio" name="rating" value="{{ $stars }}" required @checked((int) old('rating', $ownReview?->rating) === $stars)>
                                        {{ $stars }} ★
                                    </label>
                                @endforeach
                            </div>
                            @error('rating', 'review')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </fieldset>
                        <x-form.input name="title" label="Title (optional)" bag="review" :value="$ownReview?->title" maxlength="120" />
                        <div>
                            <label for="body" class="block text-sm font-medium">Your review</label>
                            <textarea id="body" name="body" rows="4" required minlength="10" maxlength="2000" class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-sm">{{ old('body', $ownReview?->body) }}</textarea>
                            @error('body', 'review')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <x-form.button>Submit review</x-form.button>
                    </form>
                @else
                    <p class="text-sm">
                        <a href="{{ route('login') }}" class="font-medium text-indigo-600 hover:underline">Sign in</a> to write a review.
                    </p>
                @endauth
            </div>
        </section>

        @if ($related->isNotEmpty())
            <section class="mt-16">
                <h2 class="mb-6 text-xl font-semibold">You may also like</h2>
                <x-product-grid :products="$related" />
            </section>
        @endif

        @if ($recent->isNotEmpty())
            <section class="mt-16">
                <h2 class="mb-6 text-xl font-semibold">Recently viewed</h2>
                <x-product-grid :products="$recent" />
            </section>
        @endif
    </div>
</x-layouts.storefront>
