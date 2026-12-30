<x-layouts.storefront :title="__('Shopping Cart')" :noindex="true">
    <div class="mx-auto max-w-5xl px-4 py-8">
        <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ __('Shopping Cart') }}</h1>

        <x-flash class="mt-4" />

        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                {{ $errors->first() }}
            </div>
        @endif

        @if (! $cart || $cart->items->isEmpty())
            <div class="mt-8 rounded-2xl border border-slate-200/80 bg-white p-10 text-center shadow-sm">
                <p class="text-slate-600">{{ __('Your cart is empty.') }}</p>
                <a href="{{ route('home') }}" class="mt-4 inline-flex items-center rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-5 py-2.5 text-sm font-bold text-white shadow-md shadow-sky-500/25">
                    {{ __('Continue shopping') }}
                </a>
            </div>
        @else
            <div class="mt-8 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
                <ul class="divide-y divide-slate-100">
                    @foreach ($cart->items as $item)
                        <li class="flex flex-wrap items-center gap-4 py-5">
                            <div class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-slate-100">
                                @if ($item->product->imageUrl())
                                    <img src="{{ $item->product->imageUrl() }}" alt="{{ $item->product->localized('name') }}" class="h-full w-full object-cover">
                                @endif
                            </div>

                            <div class="min-w-48 flex-1">
                                @if ($item->product->is_active)
                                    <a href="{{ route('products.show', $item->product) }}" class="font-semibold text-slate-900 hover:text-sky-600">{{ $item->product->localized('name') }}</a>
                                @else
                                    <span class="font-semibold text-slate-900">{{ $item->product->localized('name') }}</span>
                                @endif
                                @if ($item->variant)
                                    <p class="text-xs text-slate-500">{{ $item->variant->localized('name') }}</p>
                                @endif
                                <p class="mt-0.5 text-xs text-slate-500">{{ \App\Support\Money::format($item->unitPrice()) }}</p>
                                @if ($problem = $item->problem())
                                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $problem }}</p>
                                @endif
                            </div>

                            <form method="post" action="{{ route('cart.items.update', $item) }}" class="flex items-center gap-2">
                                @csrf
                                @method('patch')
                                <label for="qty-{{ $item->id }}" class="sr-only">{{ __('Quantity') }}</label>
                                <input id="qty-{{ $item->id }}" type="number" name="quantity" value="{{ $item->quantity }}" min="1" max="{{ \App\Services\CartService::maxLineQuantity() }}" class="w-20 rounded-xl border border-slate-200 px-2.5 py-1.5 text-sm">
                                <button type="submit" class="text-xs font-semibold text-sky-600 hover:underline">{{ __('Update') }}</button>
                            </form>

                            <p class="w-24 text-right font-bold text-slate-900">{{ \App\Support\Money::format($item->lineTotal()) }}</p>

                            <form method="post" action="{{ route('cart.items.destroy', $item) }}">
                                @csrf
                                @method('delete')
                                <button type="submit" class="text-xs font-medium text-rose-600 hover:underline">{{ __('Remove') }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-6 flex flex-col items-end gap-3 border-t border-slate-100 pt-6">
                    <p class="text-lg font-bold text-slate-900">{{ __('Subtotal') }}: <x-price :cents="$cart->subtotal()" /></p>
                    @if ($cart->items->contains(fn ($item) => $item->problem() !== null))
                        <x-form.button disabled>{{ __('Proceed to Checkout') }}</x-form.button>
                    @else
                        <a href="{{ route('checkout') }}" class="inline-flex justify-center rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-sky-500/25 transition hover:from-sky-400 hover:to-indigo-500">
                            {{ __('Proceed to Checkout') }}
                        </a>
                    @endif
                    <a href="{{ route('home') }}" class="text-xs font-semibold text-sky-600 hover:underline">{{ __('Continue shopping') }}</a>
                </div>
            </div>
        @endif
    </div>
</x-layouts.storefront>
