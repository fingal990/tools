<x-layouts.account :title="$address->exists ? 'Edit address' : 'Add address'">
    <form
        method="post"
        action="{{ $address->exists ? route('account.addresses.update', $address->id) : route('account.addresses.store') }}"
        class="grid max-w-2xl gap-4 sm:grid-cols-2"
    >
        @csrf
        @if ($address->exists)
            @method('put')
        @endif

        <x-form.input name="first_name" label="First name" :value="$address->first_name" autocomplete="given-name" required />
        <x-form.input name="last_name" label="Last name" :value="$address->last_name" autocomplete="family-name" required />

        <div class="sm:col-span-2">
            <label for="country_code" class="block text-sm font-medium">Country</label>
            <select id="country_code" name="country_code" autocomplete="country" required class="mt-1 w-full rounded-md border border-gray-300 px-3 py-2">
                @foreach (config('countries') as $code => $countryName)
                    <option value="{{ $code }}" @selected(old('country_code', $address->country_code) === $code)>{{ $countryName }}</option>
                @endforeach
            </select>
            @error('country_code')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="sm:col-span-2">
            <x-form.input name="company" label="Company (optional)" :value="$address->company" autocomplete="organization" />
        </div>
        <div class="sm:col-span-2">
            <x-form.input name="line1" label="Address" :value="$address->line1" autocomplete="address-line1" required />
        </div>
        <div class="sm:col-span-2">
            <x-form.input name="line2" label="Apartment, suite, etc. (optional)" :value="$address->line2" autocomplete="address-line2" />
        </div>

        <x-form.input name="city" label="City" :value="$address->city" autocomplete="address-level2" required />
        <x-form.input name="state" label="State / Province" :value="$address->state" autocomplete="address-level1" hint="Required for the United States, Canada and Australia." />
        <x-form.input name="postal_code" label="ZIP / Postal code" :value="$address->postal_code" autocomplete="postal-code" />
        <x-form.input name="phone" type="tel" label="Phone (optional)" :value="$address->phone" autocomplete="tel" />

        <label class="flex items-center gap-2 text-sm sm:col-span-2">
            <input type="hidden" name="is_default" value="0">
            <input type="checkbox" name="is_default" value="1" class="rounded border-gray-300" @checked(old('is_default', $address->is_default))>
            Use as my default address
        </label>

        <div class="flex items-center gap-4 sm:col-span-2">
            <x-form.button>Save address</x-form.button>
            <a href="{{ route('account.addresses.index') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
        </div>
    </form>
</x-layouts.account>
