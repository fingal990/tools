<x-layouts.storefront title="Checkout" :noindex="true">
    <div class="mx-auto max-w-5xl px-4 py-8">
        <h1 class="text-3xl font-bold">Checkout</h1>
        <div class="mt-3"><x-checkout-steps current="address" /></div>

        <div class="mt-8 grid gap-10 lg:grid-cols-3">
            <form method="post" action="{{ route('checkout.address') }}" class="space-y-8 lg:col-span-2">
                @csrf

                <section>
                    <h2 class="text-lg font-semibold">Contact</h2>
                    @if ($user)
                        <p class="mt-2 text-sm text-gray-600">Signed in as {{ $user->email }}. Order updates will be sent to this address.</p>
                    @else
                        <p class="mt-2 text-sm text-gray-600">
                            Have an account? <a href="{{ route('checkout.sign-in') }}" class="text-indigo-600 hover:underline">Sign in</a>
                        </p>
                        <div class="mt-4">
                            <x-form.input name="email" type="email" label="Email" :value="$email" autocomplete="email" required hint="We will send your order confirmation here." />
                        </div>
                    @endif
                </section>

                <section>
                    <h2 class="text-lg font-semibold">Shipping address</h2>

                    @if ($countries === [])
                        <p class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Shipping is not set up yet. Please check back soon.</p>
                    @endif

                    @if ($savedAddresses->isNotEmpty())
                        <fieldset class="mt-4 space-y-3">
                            <legend class="sr-only">Choose an address</legend>
                            @foreach ($savedAddresses as $saved)
                                <label class="flex gap-3 rounded-md border border-gray-200 p-4 text-sm has-checked:border-indigo-500">
                                    <input type="radio" name="address_id" value="{{ $saved->id }}" class="mt-1" @checked((string) old('address_id', $selectedAddressId) === (string) $saved->id)>
                                    <span>{{ implode(', ', $saved->lines()) }}</span>
                                </label>
                            @endforeach
                            <label class="flex gap-3 rounded-md border border-gray-200 p-4 text-sm has-checked:border-indigo-500">
                                <input type="radio" name="address_id" value="new" class="mt-1" @checked(old('address_id', $selectedAddressId ? null : 'new') === 'new')>
                                <span>Use a new address (fill in below)</span>
                            </label>
                            @error('address_id')
                                <p class="text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </fieldset>
                    @endif

                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <x-form.input name="first_name" label="First name" :value="$address['first_name'] ?? null" autocomplete="given-name" />
                        <x-form.input name="last_name" label="Last name" :value="$address['last_name'] ?? null" autocomplete="family-name" />

                        <div class="sm:col-span-2">
                            <label for="country_code" class="block text-sm font-medium">Country</label>
                            <select id="country_code" name="country_code" autocomplete="country" class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2">
                                @foreach ($countries as $code => $countryName)
                                    <option value="{{ $code }}" @selected(old('country_code', $address['country_code'] ?? null) === $code)>{{ $countryName }}</option>
                                @endforeach
                            </select>
                            @error('country_code')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <x-form.input name="company" label="Company (optional)" :value="$address['company'] ?? null" autocomplete="organization" />
                        </div>
                        <div class="sm:col-span-2">
                            <x-form.input name="line1" label="Address" :value="$address['line1'] ?? null" autocomplete="address-line1" />
                        </div>
                        <div class="sm:col-span-2">
                            <x-form.input name="line2" label="Apartment, suite, etc. (optional)" :value="$address['line2'] ?? null" autocomplete="address-line2" />
                        </div>
                        <x-form.input name="city" label="City" :value="$address['city'] ?? null" autocomplete="address-level2" />
                        <x-form.input name="state" label="State / Province" :value="$address['state'] ?? null" autocomplete="address-level1" hint="Required for the United States, Canada and Australia." />
                        <x-form.input name="postal_code" label="ZIP / Postal code" :value="$address['postal_code'] ?? null" autocomplete="postal-code" />
                        <x-form.input name="phone" type="tel" label="Phone" :value="$address['phone'] ?? null" autocomplete="tel" hint="Carriers may call if there is a delivery problem." />

                        @if ($user)
                            <label class="flex items-center gap-2 text-sm sm:col-span-2">
                                <input type="hidden" name="save_address" value="0">
                                <input type="checkbox" name="save_address" value="1" class="rounded border-gray-300" @checked(old('save_address', true))>
                                Save this address to my account
                            </label>
                        @endif
                    </div>
                </section>

                <x-form.button>Continue to shipping</x-form.button>
            </form>

            <aside class="rounded-lg bg-gray-50 p-5 lg:col-span-1">
                <h2 class="font-semibold">Order summary</h2>
                <div class="mt-3"><x-cart-summary :cart="$cart" /></div>
                <p class="mt-4 flex justify-between border-t border-gray-200 pt-4 font-medium">
                    <span>Subtotal</span>
                    <span>{{ \App\Support\Money::format($cart->subtotal()) }}</span>
                </p>
                <a href="{{ route('cart.index') }}" class="mt-4 inline-block text-sm text-indigo-600 hover:underline">Edit cart</a>
            </aside>
        </div>
    </div>
</x-layouts.storefront>
