{{-- 商品页询盘表单：写入后台「客户留言与询盘」（来源：商品询盘），并发邮件到店铺联系邮箱。 --}}
@php
    $bag = $errors->getBag('inquiry');
    $inputClass = 'mt-1.5 w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-slate-900 transition focus:border-sky-400 focus:outline-none focus:ring-2 focus:ring-sky-500/20';
    $fieldError = fn (string $field) => $bag->has($field) ? 'border-rose-400' : 'border-slate-200';
    $customer = auth('web')->user();
@endphp
<section id="product-inquiry" class="mt-10 scroll-mt-28 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm lg:p-8" aria-labelledby="product-inquiry-title">
    <h2 id="product-inquiry-title" class="text-xl font-bold text-slate-900">{{ __('Send an inquiry') }}</h2>
    <p class="mt-1 text-sm text-slate-500">{{ __('Ask about prices for larger quantities, custom sizes, delivery or installation. We usually reply within one business day.') }}</p>

    @if (session('contact_sent'))
        <div role="status" class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('contact_sent') }}</div>
    @endif

    <form method="POST" action="{{ route('contact.store') }}" class="relative mt-5 grid gap-4 sm:grid-cols-2" novalidate>
        @csrf
        <input type="hidden" name="source" value="product">
        <input type="hidden" name="product_id" value="{{ $product->id }}">
        @include('storefront.partials.bot-trap')

        @foreach ([
            ['name', __('Your name'), 'text', 'name', 100, true, $customer?->name],
            ['email', __('Email address'), 'email', 'email', 255, true, $customer?->email],
            ['company', __('Company'), 'text', 'organization', 150, false, null],
            ['phone', __('WhatsApp / phone'), 'tel', 'tel', 40, false, null],
        ] as [$field, $label, $type, $autocomplete, $max, $required, $default])
            <div>
                <label for="inquiry-{{ $field }}" class="block text-sm font-semibold text-slate-700">{{ $label }}@unless ($required) <span class="font-normal text-slate-400">({{ __('optional') }})</span>@endunless</label>
                <input id="inquiry-{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field, $default) }}" maxlength="{{ $max }}" autocomplete="{{ $autocomplete }}" @required($required)
                       class="{{ $inputClass }} {{ $fieldError($field) }}" @if ($bag->has($field)) aria-invalid="true" aria-describedby="inquiry-{{ $field }}-error" @endif>
                @if ($bag->has($field))
                    <p id="inquiry-{{ $field }}-error" class="mt-1 text-xs font-medium text-rose-600">{{ $bag->first($field) }}</p>
                @endif
            </div>
        @endforeach

        <div class="sm:col-span-2">
            <label for="inquiry-message" class="block text-sm font-semibold text-slate-700">{{ __('Message') }}</label>
            <textarea id="inquiry-message" name="message" rows="4" maxlength="5000" required
                      class="{{ $inputClass }} {{ $fieldError('message') }}" @if ($bag->has('message')) aria-invalid="true" aria-describedby="inquiry-message-error" @endif>{{ old('message', __("Hello, I'm interested in :product. Please send me your best price and lead time.", ['product' => $product->localized('name')])) }}</textarea>
            @if ($bag->has('message'))
                <p id="inquiry-message-error" class="mt-1 text-xs font-medium text-rose-600">{{ $bag->first('message') }}</p>
            @endif
        </div>

        <div class="sm:col-span-2">
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-6 py-3 text-sm font-bold text-white transition hover:bg-slate-800">
                {{ __('Send inquiry') }} →
            </button>
        </div>
    </form>
</section>
