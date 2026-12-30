{{-- 商品页底部的询盘区块（表单在 product-inquiry-form，和「Inquiry Now」弹窗共用）。 --}}
<section id="product-inquiry" class="mt-10 scroll-mt-28 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm lg:p-8" aria-labelledby="product-inquiry-title">
    <h2 id="product-inquiry-title" class="text-xl font-bold text-slate-900">{{ __('Send an inquiry') }}</h2>
    <p class="mt-1 mb-5 text-sm text-slate-500">{{ __('Ask about prices for larger quantities, custom sizes, delivery or installation. We usually reply within one business day.') }}</p>

    @include('storefront.partials.product-inquiry-form', ['product' => $product, 'form' => 'inline'])
</section>
