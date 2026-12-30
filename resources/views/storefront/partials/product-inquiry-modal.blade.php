{{-- 「Inquiry Now」弹窗：按钮 $dispatch('open-inquiry') 打开，Esc 或点外面关闭。提交失败或成功后回到页面时自动重新打开。 --}}
@php
    $modalOpen = (old('_form') === 'modal' && $errors->getBag('inquiry')->any()) || (session('contact_sent') && session('inquiry_form') === 'modal');
@endphp
<div x-data="{ open: @js($modalOpen) }"
     x-init="$watch('open', (value) => document.documentElement.classList.toggle('overflow-hidden', value)); if (open) { document.documentElement.classList.add('overflow-hidden') }"
     @open-inquiry.window="open = true; $nextTick(() => $refs.panel.querySelector('[name=name]')?.focus())"
     @keydown.escape.window="open = false"
     x-show="open" x-cloak
     class="fixed inset-0 z-[70] flex items-start justify-center overflow-y-auto bg-slate-950/60 px-4 py-8 backdrop-blur-sm sm:py-14"
     role="dialog" aria-modal="true" aria-labelledby="inquiry-modal-title">
    <div x-ref="panel" x-show="open" x-transition @click.outside="open = false" class="w-full max-w-2xl rounded-2xl bg-white shadow-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-5">
            <div class="min-w-0">
                <h2 id="inquiry-modal-title" class="text-lg font-extrabold text-slate-900">{{ __('Inquiry Now') }}</h2>
                <p class="mt-0.5 truncate text-sm text-slate-500">{{ $product->localized('name') }}</p>
            </div>
            <button type="button" class="-mt-1 -mr-2 rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" @click="open = false" aria-label="{{ __('Close') }}">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="px-6 py-5">
            <p class="mb-5 text-sm text-slate-500">{{ __('Tell us the quantity, screen size and where it will be used. We usually reply within one business day.') }}</p>
            @include('storefront.partials.product-inquiry-form', ['product' => $product, 'form' => 'modal'])
        </div>
    </div>
</div>
