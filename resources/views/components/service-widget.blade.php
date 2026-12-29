{{--
    Floating customer service buttons on every storefront page: WhatsApp, WeChat QR code,
    live chat (third-party script loaded on first click) and an email form that is saved
    as a customer message (source "widget"). Buttons without an account set in the admin are hidden.
--}}
@php
    $service = app(\App\Support\CustomerService::class);
    $routeProduct = request()->route('product');
    $aboutProduct = $routeProduct instanceof \App\Models\Product ? $routeProduct : null;
    $whatsapp = $service->whatsappUrl($aboutProduct?->localized('name'));
    $chat = $service->chat();
    // Error pages (404, 500) are rendered without the shared $errors bag.
    $widgetErrors = ($errors ?? new \Illuminate\Support\ViewErrorBag)->getBag('widget');
    $emailOpen = $widgetErrors->any() || session()->has('widget_sent');
    $inputClass = 'mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-400 focus:outline-none focus:ring-2 focus:ring-sky-500/20';
@endphp
<div class="service-widget fixed right-4 z-40 flex flex-col items-end gap-3 sm:right-6"
     x-data="serviceWidget({ chat: @js($chat), emailOpen: @js($emailOpen) })" @keydown.escape.window="open = false; panel = null">
    <div x-show="open" x-cloak x-transition.origin.bottom.right id="service-widget-panel"
         class="w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white text-sm shadow-2xl shadow-slate-900/20">
        <div class="bg-slate-950 px-4 py-3 text-white">
            <p class="font-bold">{{ __('Talk to our team') }}</p>
            <p class="text-xs text-slate-300">{{ __('Quick answers on prices, sizes and delivery.') }}</p>
        </div>

        <div class="divide-y divide-slate-100">
            @if ($whatsapp)
                <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="flex items-center gap-3 px-4 py-3 font-semibold text-slate-800 hover:bg-emerald-50">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-emerald-500 text-white" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.3 14.2c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.1-4.5-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.9s.7-2 1-2.3c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.4.6-.3.4c-.1.1-.3.3-.1.6.2.3.7 1.2 1.6 1.9 1.1 1 2 1.3 2.3 1.4.3.1.5.1.6-.1l.8-1c.2-.3.4-.2.7-.1l1.9.9c.3.1.5.2.5.3.1.1.1.7-.1 1.3Z"/></svg>
                    </span>
                    WhatsApp
                </a>
            @endif

            @if ($service->hasWechat())
                <div>
                    <button type="button" @click="show('wechat')" :aria-expanded="panel === 'wechat'" class="flex w-full items-center gap-3 px-4 py-3 text-left font-semibold text-slate-800 hover:bg-emerald-50">
                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-green-600 text-xs font-black text-white" aria-hidden="true">微</span>
                        WeChat
                    </button>
                    <div x-show="panel === 'wechat'" x-cloak class="px-4 pb-4 text-center">
                        @if ($qr = $service->wechatQrUrl())
                            <img src="{{ $qr }}" alt="WeChat QR code" loading="lazy" class="mx-auto h-40 w-40 rounded-lg border border-slate-200 object-contain">
                            <p class="mt-2 text-xs text-slate-500">{{ __('Scan with WeChat to add us.') }}</p>
                        @endif
                        @if ($service->wechatId())
                            <p class="mt-1 text-xs text-slate-600">{{ __('WeChat ID') }}: <strong class="select-all font-mono">{{ $service->wechatId() }}</strong></p>
                        @endif
                    </div>
                </div>
            @endif

            @if ($chat)
                <button type="button" @click="openChat()" class="flex w-full items-center gap-3 px-4 py-3 text-left font-semibold text-slate-800 hover:bg-sky-50">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-sky-500 text-white" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5m-9 6 2.6-2.6A2 2 0 0 1 8 17h10a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v14Z"/></svg>
                    </span>
                    <span>{{ __('Live chat') }} <span x-show="chatLoading" x-cloak class="text-xs font-normal text-slate-400">{{ __('loading…') }}</span></span>
                </button>
            @endif

            <div>
                <button type="button" @click="show('email')" :aria-expanded="panel === 'email'" class="flex w-full items-center gap-3 px-4 py-3 text-left font-semibold text-slate-800 hover:bg-indigo-50">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-500 text-white" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7l9 6 9-6M5 19h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2Z"/></svg>
                    </span>
                    {{ __('Email us') }}
                </button>
                <div x-show="panel === 'email'" x-cloak class="px-4 pb-4">
                    @if (session('widget_sent'))
                        <p role="status" class="mb-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800">{{ session('widget_sent') }}</p>
                    @endif
                    <form method="post" action="{{ route('contact.store') }}" class="relative space-y-2.5" novalidate>
                        @csrf
                        <input type="hidden" name="source" value="widget">
                        @if ($aboutProduct)
                            <input type="hidden" name="product_id" value="{{ $aboutProduct->id }}">
                        @endif
                        @include('storefront.partials.bot-trap')
                        @foreach ([['name', __('Your name'), 'text', 'name', 100], ['email', __('Email address'), 'email', 'email', 255]] as [$field, $label, $type, $autocomplete, $max])
                            <div>
                                <label for="widget-{{ $field }}" class="text-xs font-semibold text-slate-600">{{ $label }}</label>
                                <input id="widget-{{ $field }}" type="{{ $type }}" name="{{ $field }}" required maxlength="{{ $max }}" autocomplete="{{ $autocomplete }}"
                                       value="{{ $widgetErrors->any() ? old($field) : (auth('web')->user()?->{$field} ?? '') }}" class="{{ $inputClass }}">
                                @if ($widgetErrors->has($field))
                                    <p class="mt-1 text-xs text-rose-600">{{ $widgetErrors->first($field) }}</p>
                                @endif
                            </div>
                        @endforeach
                        <div>
                            <label for="widget-message" class="text-xs font-semibold text-slate-600">{{ __('Message') }}</label>
                            <textarea id="widget-message" name="message" rows="3" required maxlength="5000" class="{{ $inputClass }}">{{ $widgetErrors->any() ? old('message') : ($aboutProduct ? __("I'm interested in :product.", ['product' => $aboutProduct->localized('name')]).' ' : '') }}</textarea>
                            @if ($widgetErrors->has('message'))
                                <p class="mt-1 text-xs text-rose-600">{{ $widgetErrors->first('message') }}</p>
                            @endif
                        </div>
                        <button type="submit" class="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white hover:bg-slate-800">{{ __('Send') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <button type="button" @click="toggle()" :aria-expanded="open" aria-controls="service-widget-panel"
            class="flex h-14 items-center gap-2 rounded-full bg-gradient-to-r from-sky-500 to-indigo-600 px-5 text-sm font-bold text-white shadow-xl shadow-sky-500/30 transition hover:from-sky-400 hover:to-indigo-500">
        <svg x-show="!open" viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5m-9 6 2.6-2.6A2 2 0 0 1 8 17h10a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v14Z"/></svg>
        <svg x-show="open" x-cloak viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
        <span>{{ __('Contact us') }}</span>
    </button>
</div>
