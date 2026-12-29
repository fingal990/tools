@php
    $s = $screen->summary;
    $inputClass = 'mt-1.5 w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-slate-900 transition focus:border-sky-400 focus:outline-none focus:ring-2 focus:ring-sky-500/20';
    $fieldError = fn (string $field) => $errors->has($field) ? 'border-rose-400' : 'border-slate-200';
    $validUntil = $quote->validUntil();
@endphp
<x-layouts.storefront :title="__('Quotation').' '.$quote->number" :noindex="true">
    <div class="mx-auto max-w-7xl px-4 py-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-sky-600">{{ __('Quotation') }} {{ $quote->number }}</p>
                <h1 class="mt-1 text-3xl font-extrabold tracking-tight text-slate-900">{{ $s['product_name'] }} {{ __('Solution') }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $quote->created_at->format('Y-m-d') }}
                    @if ($validUntil) · {{ __('Valid until :date', ['date' => $validUntil->format('Y-m-d')]) }} @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('quotes.pdf', $quote) }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 shadow-sm transition hover:border-sky-400 hover:text-sky-700">
                    ⤓ {{ __('Download PDF') }}
                </a>
                @if ($screen->cartLines() !== [])
                    <form method="post" action="{{ route('quotes.cart', $quote) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-4 py-2.5 text-sm font-bold text-white shadow-lg shadow-sky-500/25 transition hover:from-sky-400 hover:to-indigo-500">
                            {{ __('Add all to cart') }}
                        </button>
                    </form>
                @endif
                @if ($product?->is_active)
                    <a href="{{ route('quote.create', ['product' => $product->slug, 'mode' => $s['mode'], 'unit' => $s['unit'], 'width' => $s['input_width'], 'height' => $s['input_height'], 'columns' => $s['columns'], 'rows' => $s['rows']]) }}"
                       class="inline-flex items-center rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-600 hover:text-sky-700">{{ __('Change size') }}</a>
                @endif
            </div>
        </div>

        <x-flash class="mt-6" />
        @error('cart')
            <p role="alert" class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $message }}</p>
        @enderror

        <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs text-amber-800">
            {{ __('Keep this link private: anyone with it can open this quotation.') }}
        </p>

        <section class="mt-6 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
            @include('storefront.quote.partials.result', ['screen' => $screen])
        </section>

        <section id="quote-inquiry" class="mt-8 scroll-mt-28 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm sm:p-8" aria-labelledby="quote-inquiry-title">
            <h2 id="quote-inquiry-title" class="text-xl font-extrabold tracking-tight text-slate-900">{{ __('Send this quotation to our sales team') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('We confirm shipping, installation options and the final price, usually within one business day.') }}</p>

            @if (session('inquiry_sent'))
                <div role="status" class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('inquiry_sent') }}</div>
            @elseif ($quote->isSubmitted())
                <p class="mt-5 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">{{ __('Sent to our sales team on :date. You can send it again with new details.', ['date' => $quote->submitted_at->format('Y-m-d')]) }}</p>
            @endif

            <form method="post" action="{{ route('quotes.inquiry', $quote) }}" class="relative mt-5 grid gap-4 sm:grid-cols-2" novalidate>
                @csrf
                @include('storefront.partials.bot-trap')

                @foreach ([
                    ['name', __('Your name'), 'text', 'name', 100, true],
                    ['email', __('Email address'), 'email', 'email', 255, true],
                    ['company', __('Company'), 'text', 'organization', 150, false],
                    ['phone', __('WhatsApp / phone'), 'tel', 'tel', 40, false],
                ] as [$field, $label, $type, $autocomplete, $max, $required])
                    <div>
                        <label for="inquiry-{{ $field }}" class="block text-sm font-semibold text-slate-700">{{ $label }}@unless ($required) <span class="font-normal text-slate-400">({{ __('optional') }})</span>@endunless</label>
                        <input id="inquiry-{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field, $quote->{$field}) }}" maxlength="{{ $max }}" autocomplete="{{ $autocomplete }}" @required($required)
                               class="{{ $inputClass }} {{ $fieldError($field) }}" @error($field) aria-invalid="true" aria-describedby="inquiry-{{ $field }}-error" @enderror>
                        @error($field)
                            <p id="inquiry-{{ $field }}-error" class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                <div>
                    <label for="inquiry-country" class="block text-sm font-semibold text-slate-700">{{ __('Country / region') }} <span class="font-normal text-slate-400">({{ __('optional') }})</span></label>
                    <select id="inquiry-country" name="country" class="{{ $inputClass }} {{ $fieldError('country') }}">
                        <option value="">—</option>
                        @foreach (config('countries') as $code => $countryName)
                            <option value="{{ $code }}" @selected(old('country', $quote->country) === $code)>{{ $countryName }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label for="inquiry-message" class="block text-sm font-semibold text-slate-700">{{ __('Message') }} <span class="font-normal text-slate-400">({{ __('optional') }})</span></label>
                    <textarea id="inquiry-message" name="message" rows="4" maxlength="5000" placeholder="{{ __('Installation site, indoor/outdoor use, delivery address, deadline…') }}"
                              class="{{ $inputClass }} {{ $fieldError('message') }}">{{ old('message', $quote->message) }}</textarea>
                    @error('message')
                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-6 py-3 text-sm font-bold text-white transition hover:bg-slate-800">
                        {{ __('Send inquiry') }} →
                    </button>
                </div>
            </form>
        </section>
    </div>
</x-layouts.storefront>
