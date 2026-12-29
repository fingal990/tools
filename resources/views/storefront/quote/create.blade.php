<x-layouts.storefront
    :title="__('Online LED Screen Quotation')"
    :description="__('Enter your LED screen size, choose a cabinet and get an instant quotation with cabinets, receiving cards, power supplies and cables.')"
>
    <div class="mx-auto max-w-7xl px-4 py-8">
        <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ __('Online LED Screen Quotation') }}</h1>
        <p class="mt-2 max-w-3xl text-sm text-slate-600">{{ __('Choose a cabinet and enter the screen size you need. We work out the number of cabinets, the resolution and the accessories, then you can download the quotation as a PDF or send it to our sales team.') }}</p>

        @if ($cabinets->isEmpty())
            <p class="mt-10 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-slate-500">{{ __('Online quotation is not available yet. Please contact us for a quote.') }}</p>
        @else
            @php
                $old = fn (string $key, $default = null) => old($key, request()->query($key, $default));
                $mode = $old('mode', 'size') === 'cabinets' ? 'cabinets' : 'size';
                $unit = $old('unit', 'm') === 'ft' ? 'ft' : 'm';
            @endphp
            <div class="mt-8 grid gap-8 lg:grid-cols-[380px_1fr]"
                 x-data="quoteCalculator({ url: @js(route('quote.calculate')), mode: @js($mode), unit: @js($unit) })">
                <form x-ref="form" method="post" action="{{ route('quote.store') }}" @input="schedule()" @change="schedule()"
                      class="h-fit space-y-5 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm lg:sticky lg:top-28">
                    @csrf

                    <div>
                        <label for="quote-product" class="block text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Cabinet') }}</label>
                        <select id="quote-product" name="product_id" required class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm focus:border-sky-500 focus:bg-white focus:outline-none">
                            @foreach ($cabinets as $cabinet)
                                <option value="{{ $cabinet->id }}" @selected((int) old('product_id', $selected?->id) === $cabinet->id)>
                                    {{ $cabinet->localized('name') }} — P{{ $cabinet->spec->pitchLabel() }}, {{ $cabinet->spec->cabinet_width }}×{{ $cabinet->spec->cabinet_height }} mm
                                </option>
                            @endforeach
                        </select>
                        @error('product_id') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <fieldset>
                        <legend class="block text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Calculate by') }}</legend>
                        <div class="mt-1.5 grid grid-cols-2 gap-2 text-sm">
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 has-checked:border-sky-500 has-checked:bg-sky-50">
                                <input type="radio" name="mode" value="size" x-model="mode" @checked($mode === 'size')> {{ __('Screen size') }}
                            </label>
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 has-checked:border-sky-500 has-checked:bg-sky-50">
                                <input type="radio" name="mode" value="cabinets" x-model="mode" @checked($mode === 'cabinets')> {{ __('Cabinet count') }}
                            </label>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend class="block text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Unit') }}</legend>
                        <div class="mt-1.5 flex gap-4 text-sm">
                            <label class="flex items-center gap-2"><input type="radio" name="unit" value="m" x-model="unit" @checked($unit === 'm')> {{ __('Metres') }}</label>
                            <label class="flex items-center gap-2"><input type="radio" name="unit" value="ft" x-model="unit" @checked($unit === 'ft')> {{ __('Feet') }}</label>
                        </div>
                    </fieldset>

                    <div class="grid grid-cols-2 gap-3" x-show="mode === 'size'" @if ($mode !== 'size') x-cloak @endif>
                        <div>
                            <label for="quote-width" class="block text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Width') }} (<span x-text="unit">{{ $unit }}</span>)</label>
                            <input id="quote-width" type="number" name="width" step="0.01" min="0.1" max="1500" value="{{ $old('width', 2) }}" :required="mode === 'size'" :disabled="mode !== 'size'"
                                   class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm focus:border-sky-500 focus:bg-white focus:outline-none">
                            @error('width') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="quote-height" class="block text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Height') }} (<span x-text="unit">{{ $unit }}</span>)</label>
                            <input id="quote-height" type="number" name="height" step="0.01" min="0.1" max="1500" value="{{ $old('height', 3) }}" :required="mode === 'size'" :disabled="mode !== 'size'"
                                   class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm focus:border-sky-500 focus:bg-white focus:outline-none">
                            @error('height') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3" x-show="mode === 'cabinets'" @if ($mode !== 'cabinets') x-cloak @endif>
                        <div>
                            <label for="quote-columns" class="block text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Cabinets across') }}</label>
                            <input id="quote-columns" type="number" name="columns" min="1" max="{{ \App\Services\Quote\QuoteCalculator::MAX_SIDE_CABINETS }}" value="{{ $old('columns', 4) }}" :required="mode === 'cabinets'" :disabled="mode !== 'cabinets'"
                                   class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm focus:border-sky-500 focus:bg-white focus:outline-none">
                            @error('columns') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="quote-rows" class="block text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Cabinets down') }}</label>
                            <input id="quote-rows" type="number" name="rows" min="1" max="{{ \App\Services\Quote\QuoteCalculator::MAX_SIDE_CABINETS }}" value="{{ $old('rows', 6) }}" :required="mode === 'cabinets'" :disabled="mode !== 'cabinets'"
                                   class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm focus:border-sky-500 focus:bg-white focus:outline-none">
                            @error('rows') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-sky-500/25 transition hover:from-sky-400 hover:to-indigo-500">
                        {{ __('Generate quotation') }}
                    </button>
                    <p class="text-xs text-slate-500">{{ __('You get a private link to the quotation, a PDF download and the option to send it to our sales team.') }}</p>
                </form>

                <section aria-live="polite" class="min-w-0 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-xl font-bold text-slate-900">{{ __('Quotation preview') }}</h2>
                        <span x-show="loading" x-cloak class="text-xs font-semibold text-sky-600">{{ __('Calculating…') }}</span>
                    </div>
                    <p x-show="error" x-text="error" x-cloak role="alert" class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"></p>
                    <div x-ref="result" class="mt-5">
                        <noscript><p class="text-sm text-slate-500">{{ __('Click “Generate quotation” to see the result.') }}</p></noscript>
                    </div>
                </section>
            </div>
        @endif
    </div>
</x-layouts.storefront>
