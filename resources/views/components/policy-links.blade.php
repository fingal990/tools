{{-- 配送说明 · 退货退款 · 支付方式 等已发布的政策页链接，没有就不显示。<x-policy-links class="..." /> --}}
@props(['slugs' => null])
@php($links = $slugs ? \App\Models\Page::policyLinks($slugs) : \App\Models\Page::policyLinks())
@if ($links !== [])
    <nav {{ $attributes->class('flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500') }} aria-label="{{ __('Store information') }}">
        @foreach ($links as $link)
            @unless ($loop->first)
                <span aria-hidden="true" class="text-slate-300">·</span>
            @endunless
            <a href="{{ $link['url'] }}" target="_blank" rel="noopener" class="font-medium underline decoration-slate-300 underline-offset-2 transition hover:text-sky-600 hover:decoration-sky-400">{{ $link['title'] }}</a>
        @endforeach
    </nav>
@endif
