<x-layouts.storefront title="Shopping cart" :noindex="true">
    <div class="mx-auto max-w-5xl px-4 py-8">
        <h1 class="text-3xl font-bold">Shopping cart</h1>

        <x-flash class="mt-4" />

        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        @if (! $cart || $cart->items->isEmpty())
            <p class="mt-8 text-gray-600">Your cart is empty.</p>
            <a href="{{ route('home') }}" class="mt-4 inline-block text-indigo-600 hover:underline">Continue shopping</a>
        @else
            <ul class="mt-8 divide-y divide-gray-200 border-y border-gray-200">
                @foreach ($cart->items as $item)
                    <li class="flex flex-wrap items-center gap-4 py-5">
                        <div class="h-20 w-20 shrink-0 overflow-hidden rounded-md bg-gray-100">
                            @if ($item->product->imageUrl())
                                <img src="{{ $item->product->imageUrl() }}" alt="{{ $item->product->name }}" class="h-full w-full object-cover">
                            @endif
                        </div>

                        <div class="min-w-48 flex-1">
                            @if ($item->product->is_active)
                                <a href="{{ route('products.show', $item->product) }}" class="font-medium hover:text-indigo-600">{{ $item->product->name }}</a>
                            @else
                                <span class="font-medium">{{ $item->product->name }}</span>
                            @endif
                            @if ($item->variant)
                                <p class="text-sm text-gray-500">{{ $item->variant->name }}</p>
                            @endif
                            <p class="text-sm text-gray-500">{{ \App\Support\Money::format($item->unitPrice()) }} each</p>
                            @if ($problem = $item->problem())
                                <p class="mt-1 text-sm text-red-600">{{ $problem }}</p>
                            @endif
                        </div>

                        <form method="post" action="{{ route('cart.items.update', $item) }}" class="flex items-center gap-2">
                            @csrf
                            @method('patch')
                            <label for="qty-{{ $item->id }}" class="sr-only">Quantity</label>
                            <input id="qty-{{ $item->id }}" type="number" name="quantity" value="{{ $item->quantity }}" min="1" max="{{ \App\Services\CartService::MAX_LINE_QUANTITY }}" class="w-20 rounded-md border border-gray-300 px-2 py-1">
                            <button type="submit" class="text-sm text-indigo-600 hover:underline">Update</button>
                        </form>

                        <p class="w-24 text-right font-medium">{{ \App\Support\Money::format($item->lineTotal()) }}</p>

                        <form method="post" action="{{ route('cart.items.destroy', $item) }}">
                            @csrf
                            @method('delete')
                            <button type="submit" class="text-sm text-red-600 hover:underline">Remove</button>
                        </form>
                    </li>
                @endforeach
            </ul>

            <div class="mt-6 flex flex-col items-end gap-3">
                <p class="text-lg">Subtotal: <span class="font-semibold">{{ \App\Support\Money::format($cart->subtotal()) }}</span></p>
                <p class="text-sm text-gray-500">Shipping, taxes and discount codes are applied at checkout.</p>
                @if ($cart->items->contains(fn ($item) => $item->problem() !== null))
                    <x-form.button disabled>Checkout</x-form.button>
                    <p class="text-xs text-red-600">Please fix the items marked above to continue.</p>
                @else
                    <a href="{{ route('checkout') }}" class="inline-flex justify-center rounded-md bg-indigo-600 px-5 py-2.5 font-medium text-white hover:bg-indigo-700">Checkout</a>
                @endif
                <a href="{{ route('home') }}" class="text-sm text-indigo-600 hover:underline">Continue shopping</a>
            </div>
        @endif
    </div>
</x-layouts.storefront>
