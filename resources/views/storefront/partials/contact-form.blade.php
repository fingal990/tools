{{-- 联系我们模板：店铺联系方式 + 留言表单（提交到 contact.store）。 --}}
@php
    $store = app(\App\Support\StoreSettings::class);
    $inputClass = 'mt-1.5 w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-slate-900 transition focus:border-sky-400 focus:outline-none focus:ring-2 focus:ring-sky-500/20';
    $fieldError = fn (string $field) => $errors->has($field) ? 'border-rose-400' : 'border-slate-200';
@endphp
<div class="mt-6 grid gap-6 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
    @if ($store->get('contact_email') || $store->get('phone') || $store->get('address'))
        <aside class="h-fit rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
            <h2 class="text-base font-bold text-slate-900">{{ __('Get in touch') }}</h2>
            <dl class="mt-4 space-y-4 text-sm">
                @if ($store->get('contact_email'))
                    <div>
                        <dt class="text-xs font-semibold text-slate-500">{{ __('Email address') }}</dt>
                        <dd class="mt-0.5"><a href="mailto:{{ $store->get('contact_email') }}" class="font-semibold text-sky-600 hover:underline">{{ $store->get('contact_email') }}</a></dd>
                    </div>
                @endif
                @if ($store->get('phone'))
                    <div>
                        <dt class="text-xs font-semibold text-slate-500">{{ __('Phone') }}</dt>
                        <dd class="mt-0.5 text-slate-800">{{ $store->get('phone') }}</dd>
                    </div>
                @endif
                @if ($store->get('address'))
                    <div>
                        <dt class="text-xs font-semibold text-slate-500">{{ __('Address') }}</dt>
                        <dd class="mt-0.5 whitespace-pre-line text-slate-800">{{ $store->get('address') }}</dd>
                    </div>
                @endif
            </dl>
        </aside>
    @endif

    <section id="contact-form" @class(['scroll-mt-28 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm sm:p-8', 'md:col-span-2' => ! ($store->get('contact_email') || $store->get('phone') || $store->get('address'))])
             aria-labelledby="contact-form-title">
        <h2 id="contact-form-title" class="text-xl font-extrabold tracking-tight text-slate-900">{{ __('Send us a message') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('We usually reply within one business day.') }}</p>

        @if (session('contact_sent'))
            <div role="status" class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('contact_sent') }}</div>
        @endif

        <form method="POST" action="{{ route('contact.store') }}" class="mt-5 grid gap-4 sm:grid-cols-2" novalidate>
            @csrf
            <input type="hidden" name="_t" value="{{ \App\Http\Requests\ContactRequest::timestamp() }}">
            {{-- 陷阱字段：真人看不到，机器人会填 --}}
            <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
                <label for="contact-website">{{ __('Leave this field empty') }}</label>
                <input id="contact-website" type="text" name="website" tabindex="-1" autocomplete="off">
            </div>

            @foreach ([['name', __('Your name'), 'text', 'name', 100, true], ['email', __('Email address'), 'email', 'email', 255, true]] as [$field, $label, $type, $autocomplete, $max, $required])
                <div>
                    <label for="contact-{{ $field }}" class="block text-sm font-semibold text-slate-700">{{ $label }}</label>
                    <input id="contact-{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ old($field) }}" maxlength="{{ $max }}" autocomplete="{{ $autocomplete }}" @required($required)
                           class="{{ $inputClass }} {{ $fieldError($field) }}" @error($field) aria-invalid="true" aria-describedby="contact-{{ $field }}-error" @enderror>
                    @error($field)
                        <p id="contact-{{ $field }}-error" class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>
            @endforeach

            <div class="sm:col-span-2">
                <label for="contact-order" class="block text-sm font-semibold text-slate-700">{{ __('Order number (optional)') }}</label>
                <input id="contact-order" type="text" name="order_number" value="{{ old('order_number') }}" maxlength="40"
                       class="{{ $inputClass }} {{ $fieldError('order_number') }} block sm:max-w-xs" @error('order_number') aria-invalid="true" @enderror>
                @error('order_number')
                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="sm:col-span-2">
                <label for="contact-message" class="block text-sm font-semibold text-slate-700">{{ __('Message') }}</label>
                <textarea id="contact-message" name="message" rows="6" maxlength="5000" required
                          class="{{ $inputClass }} {{ $fieldError('message') }}" @error('message') aria-invalid="true" aria-describedby="contact-message-error" @enderror>{{ old('message') }}</textarea>
                @error('message')
                    <p id="contact-message-error" class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="sm:col-span-2">
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-sky-500/25 transition hover:from-sky-400 hover:to-indigo-500">
                    {{ __('Send message') }} →
                </button>
            </div>
        </form>
    </section>
</div>
