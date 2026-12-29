<x-layouts.storefront title="Checkout" :noindex="true">
    <div class="mx-auto max-w-5xl px-4 py-8">
        <h1 class="text-3xl font-bold">Checkout</h1>
        <div class="mt-3"><x-checkout-steps current="review" /></div>

        <x-flash class="mt-6" />

        @if ($errors->any() && ! $errors->has('coupon'))
            <div role="alert" class="mt-6 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="mt-8 grid gap-10 lg:grid-cols-3">
            <div class="space-y-8 lg:col-span-2">
                <section class="rounded-lg border border-gray-200 p-5 text-sm">
                    <div class="flex justify-between">
                        <h2 class="font-semibold">Ship to</h2>
                        <a href="{{ route('checkout') }}" class="text-indigo-600 hover:underline">Change</a>
                    </div>
                    <address class="mt-2 not-italic text-gray-700">
                        {{ implode(', ', (new \App\Models\Address($address))->lines()) }}
                    </address>
                    <p class="mt-2 text-gray-500">Confirmation to {{ $email }}</p>
                </section>

                @if (! $quote->canShip())
                    <p class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        Sorry, we do not ship to {{ config('countries.'.$address['country_code']) }} yet.
                        <a href="{{ route('checkout') }}" class="font-medium underline">Use another address</a>
                    </p>
                @else
                    <section>
                        <h2 class="text-lg font-semibold">Shipping method</h2>
                        {{-- Changing the method reloads the page so the totals are recalculated. --}}
                        <form method="get" action="{{ route('checkout.review') }}" class="mt-4 space-y-3">
                            @foreach ($quote->shippingOptions as $option)
                                <label class="flex items-center justify-between gap-3 rounded-md border border-gray-200 p-4 text-sm has-checked:border-indigo-500">
                                    <span class="flex items-center gap-3">
                                        <input type="radio" name="shipping" value="{{ $option->method->id }}" onchange="this.form.submit()" @checked($quote->shipping->method->id === $option->method->id)>
                                        <span>
                                            <span class="font-medium">{{ $option->method->name }}</span>
                                            @if ($option->method->description)
                                                <span class="block text-gray-500">{{ $option->method->description }}</span>
                                            @endif
                                        </span>
                                    </span>
                                    <span class="font-medium">{{ $option->price === 0 ? 'Free' : \App\Support\Money::format($option->price) }}</span>
                                </label>
                            @endforeach
                            <noscript><button type="submit" class="text-sm text-indigo-600 underline">Update shipping</button></noscript>
                        </form>
                    </section>

                    <form id="place-order" method="post" action="{{ route('checkout.place') }}" class="space-y-8">
                        @csrf
                        <input type="hidden" name="shipping_method_id" value="{{ $quote->shipping->method->id }}">
                        <input type="hidden" name="expected_total" value="{{ $quote->total() }}">

                        <section>
                            <h2 class="text-lg font-semibold">Payment</h2>
                            @if ($gateways === [])
                                <p class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                                    Online payment is not available yet. Please check back soon.
                                </p>
                            @else
                                <div class="mt-4 space-y-3">
                                    @foreach ($gateways as $id => $gateway)
                                        <label class="flex items-center gap-3 rounded-md border border-gray-200 p-4 text-sm has-checked:border-indigo-500">
                                            <input type="radio" name="payment_method" value="{{ $id }}" required @checked(old('payment_method', array_key_first($gateways)) === $id)>
                                            <span>
                                                <span class="block font-medium">{{ $gateway->label() }}</span>
                                                @if ($description = $gateway->description())
                                                    <span class="mt-0.5 block text-xs text-gray-500">{{ $description }}</span>
                                                @endif
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                                <p class="mt-2 text-xs text-gray-500">
                                    {{ array_key_exists('bank_transfer', $gateways) ? 'Online payments are completed securely on the provider\'s page. Bank transfer details are shown after you place the order.' : 'You will be redirected to complete the payment securely.' }}
                                </p>
                            @endif
                        </section>

                        <section>
                            <label for="customer_note" class="block text-sm font-medium">Order note (optional)</label>
                            <textarea id="customer_note" name="customer_note" rows="2" maxlength="1000" class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2 text-sm">{{ old('customer_note') }}</textarea>
                        </section>
                    </form>
                @endif
            </div>

            <aside class="h-fit rounded-lg bg-gray-50 p-5 lg:col-span-1">
                <h2 class="font-semibold">Order summary</h2>
                <div class="mt-3"><x-cart-summary :cart="$cart" /></div>

                <dl class="mt-4 space-y-2 border-t border-gray-200 pt-4 text-sm">
                    <div class="flex justify-between"><dt>Subtotal</dt><dd>{{ \App\Support\Money::format($quote->subtotal) }}</dd></div>
                    @if ($quote->discount() > 0)
                        <div class="flex justify-between text-green-700">
                            <dt>Discount ({{ $quote->coupon->code ?? $quote->coupon->name }})</dt>
                            <dd>−{{ \App\Support\Money::format($quote->discount()) }}</dd>
                        </div>
                    @endif
                    <div class="flex justify-between">
                        <dt>Shipping</dt>
                        <dd>{{ $quote->canShip() ? ($quote->shippingTotal() === 0 ? 'Free' : \App\Support\Money::format($quote->shippingTotal())) : '—' }}</dd>
                    </div>
                    @if ($quote->taxRate)
                        <div class="flex justify-between">
                            <dt>{{ $quote->taxRate->name }} ({{ $quote->taxRate->formattedRate() }})</dt>
                            <dd>{{ \App\Support\Money::format($quote->tax) }}</dd>
                        </div>
                    @endif
                    <div class="flex justify-between border-t border-gray-200 pt-2 text-base font-semibold">
                        <dt>Total</dt>
                        <dd>{{ \App\Support\Money::format($quote->total()) }}</dd>
                    </div>
                    @if ($approxTotal = app(\App\Support\Currencies::class)->approximate($quote->total()))
                        <p class="text-right text-xs text-gray-500">{{ $approxTotal }}. You are charged in {{ config('shop.currency') }}.</p>
                    @endif
                </dl>

                <div class="mt-4 border-t border-gray-200 pt-4">
                    @if ($couponCode && $quote->coupon)
                        <form method="post" action="{{ route('checkout.coupon.remove') }}" class="flex items-center justify-between text-sm">
                            @csrf
                            @method('delete')
                            <span>Code <strong>{{ $quote->coupon->code }}</strong>: {{ $quote->coupon->summary() }}</span>
                            <button type="submit" class="text-indigo-600 hover:underline">Remove</button>
                        </form>
                    @else
                        <form method="post" action="{{ route('checkout.coupon') }}" class="flex gap-2">
                            @csrf
                            <label for="coupon" class="sr-only">Discount code</label>
                            <input id="coupon" name="coupon" value="{{ old('coupon') }}" placeholder="Discount code" class="min-w-0 flex-1 rounded-md border border-gray-300 px-3 py-2 text-sm uppercase">
                            <button type="submit" class="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium hover:bg-white">Apply</button>
                        </form>
                        @if ($quote->coupon)
                            <p class="mt-2 text-xs text-green-700">Promotion applied automatically: {{ $quote->coupon->name }}.</p>
                        @endif
                    @endif
                    @error('coupon')
                        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    @if ($couponCode && $quote->couponError)
                        <p class="mt-2 text-sm text-red-600">{{ $quote->couponError }}</p>
                    @endif
                </div>

                @if ($quote->canShip())
                    <x-form.button form="place-order" class="mt-6 w-full" :disabled="$gateways === []">Place order and pay</x-form.button>

                    @php($legal = \App\Models\Page::policyLinks([\App\Models\Page::TERMS, \App\Models\Page::PRIVACY]))
                    @php($termsUrl = $legal[\App\Models\Page::TERMS]['url'] ?? null)
                    @php($privacyUrl = $legal[\App\Models\Page::PRIVACY]['url'] ?? null)
                    @if ($termsUrl || $privacyUrl)
                        <p class="mt-3 text-xs text-gray-500">
                            By placing your order you agree to our
                            @if ($termsUrl)<a href="{{ $termsUrl }}" target="_blank" class="underline">Terms of Service</a>@endif
                            @if ($termsUrl && $privacyUrl) and @endif
                            @if ($privacyUrl)<a href="{{ $privacyUrl }}" target="_blank" class="underline">Privacy Policy</a>@endif.
                        </p>
                    @endif
                    <x-policy-links class="mt-3" />
                @else
                    <x-policy-links class="mt-4" />
                @endif
            </aside>
        </div>
    </div>
</x-layouts.storefront>
