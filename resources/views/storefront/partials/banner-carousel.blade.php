{{-- Homepage carousel from 内容管理 → 首页轮播图. The first slide shows without JavaScript. --}}
<section class="relative overflow-hidden bg-slate-950 text-white" aria-roledescription="carousel" aria-label="{{ __('Featured') }}"
         x-data="bannerCarousel({ count: {{ $banners->count() }} })"
         @mouseenter="paused = true" @mouseleave="paused = false" @focusin="paused = true" @focusout="paused = false"
         @keydown.arrow-right.prevent="next()" @keydown.arrow-left.prevent="prev()">
    <div class="relative aspect-[4/3] sm:aspect-[3/1]">
        @foreach ($banners as $index => $banner)
            @php($wholeLink = $banner->link && ! $banner->localized('button_text'))
            <div x-show="current === {{ $index }}" @if ($index > 0) x-cloak @endif
                 x-transition:enter="transition-opacity duration-700" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                 class="absolute inset-0" role="group" aria-roledescription="slide" aria-label="{{ $index + 1 }} / {{ $banners->count() }}">
                @if ($wholeLink)<a href="{{ $banner->link }}" class="block h-full">@endif
                <picture>
                    @if ($banner->mobileImageUrl())
                        <source media="(max-width: 639px)" srcset="{{ $banner->mobileImageUrl() }}">
                    @endif
                    <img src="{{ $banner->imageUrl() }}" alt="{{ $banner->altText() }}" class="h-full w-full object-cover"
                         @if ($index === 0) fetchpriority="high" @else loading="lazy" @endif>
                </picture>
                <div class="absolute inset-0 bg-gradient-to-r from-slate-950/80 via-slate-950/40 to-transparent"></div>
                <div class="absolute inset-0 mx-auto flex max-w-7xl items-center px-4 sm:px-8">
                    <div class="max-w-xl">
                        @if ($index === 0)
                            <h1 class="text-2xl font-extrabold tracking-tight sm:text-5xl">{{ $banner->localized('title') }}</h1>
                        @else
                            <h2 class="text-2xl font-extrabold tracking-tight sm:text-5xl">{{ $banner->localized('title') }}</h2>
                        @endif
                        @if ($banner->localized('subtitle'))
                            <p class="mt-3 text-sm text-slate-200 sm:mt-4 sm:text-lg">{{ $banner->localized('subtitle') }}</p>
                        @endif
                        @if ($banner->link && $banner->localized('button_text'))
                            <a href="{{ $banner->link }}" class="mt-5 inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-sky-500/30 transition hover:from-sky-400 hover:to-indigo-500 sm:mt-8">
                                {{ $banner->localized('button_text') }} →
                            </a>
                        @endif
                    </div>
                </div>
                @if ($wholeLink)</a>@endif
            </div>
        @endforeach
    </div>

    @if ($banners->count() > 1)
        <button type="button" @click="prev()" class="absolute left-3 top-1/2 hidden h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-black/40 text-white backdrop-blur transition hover:bg-black/60 sm:flex" aria-label="{{ __('Previous slide') }}">‹</button>
        <button type="button" @click="next()" class="absolute right-3 top-1/2 hidden h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-black/40 text-white backdrop-blur transition hover:bg-black/60 sm:flex" aria-label="{{ __('Next slide') }}">›</button>
        <div class="absolute inset-x-0 bottom-4 flex justify-center gap-2">
            @foreach ($banners as $index => $banner)
                <button type="button" @click="go({{ $index }})" :aria-current="current === {{ $index }}" aria-label="{{ __('Go to slide :number', ['number' => $index + 1]) }}"
                        class="h-2 rounded-full transition-all" :class="current === {{ $index }} ? 'w-6 bg-white' : 'w-2 bg-white/50 hover:bg-white/80'"></button>
            @endforeach
        </div>
    @endif
</section>
