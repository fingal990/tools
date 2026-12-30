{{--
    商品询盘表单（页面底部 $form = 'inline'，「Inquiry Now」弹窗 $form = 'modal'）。两个表单共用错误包 inquiry，
    用隐藏字段 _form 区分：错误、填过的内容和成功提示只显示在提交的那个表单里。写入后台「询盘管理」（来源：商品询盘）。
--}}
@php
    $form ??= 'inline';
    $prefix = $form === 'modal' ? 'modal-inquiry' : 'inquiry';
    $mine = old('_form', 'inline') === $form;
    $bag = $mine ? $errors->getBag('inquiry') : new \Illuminate\Support\MessageBag;
    $value = fn (string $field, mixed $default = null) => $mine ? old($field, $default) : $default;
    $inputClass = 'mt-1.5 w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-slate-900 transition focus:border-sky-400 focus:outline-none focus:ring-2 focus:ring-sky-500/20';
    $fieldError = fn (string $field) => $bag->has($field) || $bag->has($field.'.*') ? 'border-rose-400' : 'border-slate-200';
    $customer = auth('web')->user();
    $sent = session('contact_sent') && session('inquiry_form', 'inline') === $form;
    $tooLarge = $form === 'inline' && request('inquiry_error') === 'too_large';
    $maxFiles = \App\Http\Requests\ContactRequest::MAX_ATTACHMENTS;
    $maxMb = (int) (\App\Http\Requests\ContactRequest::MAX_ATTACHMENT_KB / 1024);
    $fieldErrorText = function (string $field) use ($bag): ?string {
        if ($bag->has($field)) {
            return $bag->first($field);
        }

        return collect($bag->getMessages())->first(fn ($messages, $key) => str_starts_with($key, $field.'.'))[0] ?? null;
    };
@endphp

@if ($sent)
    <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">
        {{ session('contact_sent') }} {{ __('A copy has been sent to your email.') }}
    </div>
@endif

@if ($tooLarge)
    <div role="alert" class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">
        {{ __('The attached files were too large and your inquiry was not sent. Attach at most :count files of :mb MB each and try again.', ['count' => $maxFiles, 'mb' => $maxMb]) }}
    </div>
@endif

<form method="POST" action="{{ route('contact.store') }}" enctype="multipart/form-data" class="relative grid gap-4 sm:grid-cols-2" novalidate
      x-data="{ fileError: '' }">
    @csrf
    <input type="hidden" name="source" value="product">
    <input type="hidden" name="_form" value="{{ $form }}">
    <input type="hidden" name="product_id" value="{{ $product->id }}">
    @include('storefront.partials.bot-trap')

    @foreach ([
        ['name', __('Your name'), 'text', 'name', 100, true, $customer?->name, null],
        ['email', __('Email address'), 'email', 'email', 255, true, $customer?->email, null],
        ['company', __('Company'), 'text', 'organization', 150, false, null, null],
        ['phone', __('WhatsApp / phone'), 'tel', 'tel', 40, false, null, null],
    ] as [$field, $label, $type, $autocomplete, $max, $required, $default, $placeholder])
        <div>
            <label for="{{ $prefix }}-{{ $field }}" class="block text-sm font-semibold text-slate-700">{{ $label }}@unless ($required) <span class="font-normal text-slate-400">({{ __('optional') }})</span>@endunless</label>
            <input id="{{ $prefix }}-{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ $value($field, $default) }}" maxlength="{{ $max }}" autocomplete="{{ $autocomplete }}" @required($required)
                   class="{{ $inputClass }} {{ $fieldError($field) }}" @if ($bag->has($field)) aria-invalid="true" aria-describedby="{{ $prefix }}-{{ $field }}-error" @endif>
            @if ($bag->has($field))
                <p id="{{ $prefix }}-{{ $field }}-error" class="mt-1 text-xs font-medium text-rose-600">{{ $bag->first($field) }}</p>
            @endif
        </div>
    @endforeach

    <div>
        <label for="{{ $prefix }}-country" class="block text-sm font-semibold text-slate-700">{{ __('Country / region') }} <span class="font-normal text-slate-400">({{ __('optional') }})</span></label>
        <select id="{{ $prefix }}-country" name="country" autocomplete="country" class="{{ $inputClass }} {{ $fieldError('country') }}">
            <option value="">{{ __('Select…') }}</option>
            @foreach (config('countries') as $code => $countryName)
                <option value="{{ $code }}" @selected($value('country') === $code)>{{ $countryName }}</option>
            @endforeach
        </select>
        @if ($bag->has('country'))
            <p class="mt-1 text-xs font-medium text-rose-600">{{ $bag->first('country') }}</p>
        @endif
    </div>

    <div>
        <label for="{{ $prefix }}-application" class="block text-sm font-semibold text-slate-700">{{ __('Application') }} <span class="font-normal text-slate-400">({{ __('optional') }})</span></label>
        <select id="{{ $prefix }}-application" name="application" class="{{ $inputClass }} {{ $fieldError('application') }}">
            <option value="">{{ __('Select…') }}</option>
            @foreach (\App\Models\ContactMessage::APPLICATIONS as $application)
                <option value="{{ $application }}" @selected($value('application') === $application)>{{ __($application) }}</option>
            @endforeach
        </select>
        @if ($bag->has('application'))
            <p class="mt-1 text-xs font-medium text-rose-600">{{ $bag->first('application') }}</p>
        @endif
    </div>

    @foreach ([
        ['quantity', __('Quantity'), 60, __('e.g. 24 cabinets or 12 sqm')],
        ['screen_size', __('Screen size'), 100, __('e.g. 4 m × 3 m')],
        ['expected_lead_time', __('Expected delivery'), 100, __('e.g. within 30 days')],
    ] as [$field, $label, $max, $placeholder])
        <div>
            <label for="{{ $prefix }}-{{ $field }}" class="block text-sm font-semibold text-slate-700">{{ $label }} <span class="font-normal text-slate-400">({{ __('optional') }})</span></label>
            <input id="{{ $prefix }}-{{ $field }}" type="text" name="{{ $field }}" value="{{ $value($field) }}" maxlength="{{ $max }}" placeholder="{{ $placeholder }}"
                   class="{{ $inputClass }} {{ $fieldError($field) }}">
            @if ($bag->has($field))
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $bag->first($field) }}</p>
            @endif
        </div>
    @endforeach

    <div class="sm:col-span-2">
        <label for="{{ $prefix }}-message" class="block text-sm font-semibold text-slate-700">{{ __('Message') }}</label>
        <textarea id="{{ $prefix }}-message" name="message" rows="4" maxlength="5000" required
                  class="{{ $inputClass }} {{ $fieldError('message') }}" @if ($bag->has('message')) aria-invalid="true" aria-describedby="{{ $prefix }}-message-error" @endif>{{ $value('message', __("Hello, I'm interested in :product. Please send me your best price and lead time.", ['product' => $product->localized('name')])) }}</textarea>
        @if ($bag->has('message'))
            <p id="{{ $prefix }}-message-error" class="mt-1 text-xs font-medium text-rose-600">{{ $bag->first('message') }}</p>
        @endif
    </div>

    <div class="sm:col-span-2">
        <label for="{{ $prefix }}-attachments" class="block text-sm font-semibold text-slate-700">{{ __('Drawings or site photos') }} <span class="font-normal text-slate-400">({{ __('optional') }})</span></label>
        <input id="{{ $prefix }}-attachments" type="file" name="attachments[]" multiple accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
               class="mt-1.5 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200"
               @change="
                   fileError = '';
                   const files = Array.from($event.target.files);
                   if (files.length > {{ $maxFiles }}) { fileError = @js(__('You can attach at most :max files.', ['max' => $maxFiles])); }
                   else if (files.some((f) => f.size > {{ $maxMb }} * 1024 * 1024)) { fileError = @js(__('Each file can be at most 5 MB.')); }
                   else if (files.some((f) => ! /\.(pdf|jpe?g|png)$/i.test(f.name))) { fileError = @js(__('Attach PDF, JPG or PNG files only.')); }
                   if (fileError) { $event.target.value = ''; }
               ">
        <p class="mt-1 text-xs text-slate-500">{{ __('PDF, JPG or PNG, up to :count files of :mb MB each.', ['count' => $maxFiles, 'mb' => $maxMb]) }}</p>
        <p class="mt-1 text-xs font-medium text-rose-600" x-show="fileError" x-text="fileError" x-cloak></p>
        @if ($error = $fieldErrorText('attachments'))
            <p class="mt-1 text-xs font-medium text-rose-600">{{ $error }}</p>
        @endif
    </div>

    <div class="sm:col-span-2">
        <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-6 py-3 text-sm font-bold text-white transition hover:bg-slate-800">
            {{ __('Send inquiry') }} →
        </button>
    </div>
</form>
