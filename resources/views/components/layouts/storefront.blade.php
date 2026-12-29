@props(['title' => null, 'description' => null, 'keywords' => null, 'image' => null, 'type' => 'website', 'noindex' => false, 'fullTitle' => false])

{{-- fullTitle: the title is used as is, without " | store name" (homepage TDK setting). --}}
@php
    $pageTitle = $layout->title($title, (bool) $fullTitle);
    $canonical = url()->current().(request()->integer('page') > 1 ? '?page='.request()->integer('page') : '');
    $currentLocale = app()->getLocale();
    // 店铺设置 → SEO 优化 →「禁止搜索引擎收录」（测试站用）
    $noindex = $noindex || $layout->noindex();
    $image = $image ?: $layout->defaultShareImage();
    $logoUrl = $layout->logoUrl();
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $currentLocale) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $pageTitle }}</title>
        <meta name="description" content="{{ Str::limit(strip_tags($description ?? config('app.name')), 160) }}">
        @if (filled($keywords))
            <meta name="keywords" content="{{ Str::limit(strip_tags((string) $keywords), 255, '') }}">
        @endif

        @if ($noindex)
            <meta name="robots" content="noindex, nofollow">
        @else
            <link rel="canonical" href="{{ $canonical }}">
            <meta property="og:site_name" content="{{ config('app.name') }}">
            <meta property="og:type" content="{{ $type }}">
            <meta property="og:title" content="{{ $title ?? config('app.name') }}">
            <meta property="og:description" content="{{ Str::limit(strip_tags($description ?? config('app.name')), 200) }}">
            <meta property="og:url" content="{{ $canonical }}">
            @if ($image)
                <meta property="og:image" content="{{ $image }}">
            @endif
        @endif

        @if ($faviconUrl = $layout->faviconUrl())
            <link rel="icon" href="{{ $faviconUrl }}">
        @endif
        @if ($verification = $layout->googleVerification())
            <meta name="google-site-verification" content="{{ $verification }}">
        @endif
        @if ($verification = $layout->bingVerification())
            <meta name="msvalidate.01" content="{{ $verification }}">
        @endif

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        {{ $head ?? '' }}
    </head>
    <body class="flex min-h-screen flex-col bg-slate-50/70 text-slate-900 antialiased selection:bg-sky-500 selection:text-white"
          data-stats-ping="{{ route('stats.ping') }}" data-stats-token="{{ csrf_token() }}">
        <header class="sticky top-0 z-30 border-b border-white/10 bg-slate-950/95 text-slate-100 backdrop-blur-md" x-data="{ menuOpen: false }" @keydown.escape.window="menuOpen = false">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-4 px-4 py-3.5">
                @if ($mainMenu !== [])
                    <button type="button" class="-ml-1 flex h-9 w-9 items-center justify-center rounded-lg text-slate-200 hover:bg-white/10 md:hidden"
                            @click="menuOpen = ! menuOpen" :aria-expanded="menuOpen" aria-controls="mobile-menu" aria-label="{{ __('Menu') }}">
                        <svg x-show="! menuOpen" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/></svg>
                        <svg x-show="menuOpen" x-cloak class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
                    </button>
                @endif

                <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                    @if ($logoUrl)
                        <img src="{{ $logoUrl }}" alt="{{ config('app.name') }}" class="h-9 w-auto max-w-[180px] object-contain">
                    @else
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-tr from-sky-500 to-indigo-600 text-sm font-black text-white shadow-lg shadow-sky-500/30">
                            L
                        </span>
                    @endif
                    <span class="leading-tight">
                        <span @class(['block text-lg font-extrabold tracking-tight text-white', 'sr-only' => $logoUrl])>{{ config('app.name') }}</span>
                        @if ($tagline = $layout->tagline())
                            <span class="hidden text-[11px] font-medium text-slate-400 lg:block">{{ $tagline }}</span>
                        @endif
                    </span>
                </a>

                @if ($layout->showsSearch())
                <form action="{{ route('search') }}" method="get" role="search" class="order-last w-full sm:order-none sm:ml-6 sm:w-auto sm:flex-1 sm:max-w-md">
                    <label for="site-search" class="sr-only">{{ __('Search products...') }}</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 4.5a7.5 7.5 0 0012.15 12.15z" />
                        </svg>
                        <input
                            id="site-search"
                            type="search"
                            name="q"
                            value="{{ request()->routeIs('search') ? request('q') : '' }}"
                            placeholder="{{ __('Search products...') }}"
                            class="w-full rounded-xl border border-white/15 bg-white/10 py-2 pl-9 pr-3 text-sm text-white placeholder-slate-400 transition focus:border-sky-400 focus:bg-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/30"
                        >
                    </div>
                </form>
                @endif

                <nav class="ml-auto flex items-center gap-3 sm:gap-5 text-sm">
                    @if (\App\Support\Locales::switchable())
                        <form method="post" action="{{ route('locale') }}">
                            @csrf
                            <label for="locale-switcher" class="sr-only">{{ __('Language') }}</label>
                            <select
                                id="locale-switcher"
                                name="locale"
                                onchange="this.form.submit()"
                                class="rounded-lg border border-white/15 bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-slate-200 transition hover:border-sky-400 focus:border-sky-400 focus:outline-none"
                            >
                                @foreach (\App\Support\Locales::storefront() as $localeOption)
                                    <option value="{{ $localeOption }}" @selected($currentLocale === $localeOption)>{{ ['en' => 'English', 'zh_CN' => '中文'][$localeOption] }}</option>
                                @endforeach
                            </select>
                        </form>
                    @endif

                    @if ($layout->showsCurrency() && $currencies->available() !== [])
                        <form method="post" action="{{ route('currency') }}">
                            @csrf
                            <label for="currency-switcher" class="sr-only">{{ __('Show prices in') }}</label>
                            <select
                                id="currency-switcher"
                                name="currency"
                                onchange="this.form.submit()"
                                class="rounded-lg border border-white/15 bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-slate-200 transition hover:border-sky-400 focus:border-sky-400 focus:outline-none"
                            >
                                <option value="">{{ config('shop.currency') }}</option>
                                @foreach ($currencies->available() as $code => $currencyName)
                                    <option value="{{ $code }}" @selected($currencies->selected() === $code)>≈ {{ $code }}</option>
                                @endforeach
                            </select>
                            <noscript><button type="submit">Go</button></noscript>
                        </form>
                    @endif

                    @if ($compareCount > 0)
                        <a href="{{ route('compare.index') }}" @if (request()->routeIs('compare.*')) aria-current="page" @endif
                           @class(['font-medium transition hover:text-sky-400', 'text-sky-400' => request()->routeIs('compare.*'), 'text-slate-200' => ! request()->routeIs('compare.*')])>
                            {{ __('Compare') }} <span class="rounded-md bg-white/15 px-1.5 py-0.5 text-[11px] font-bold">{{ $compareCount }}</span>
                        </a>
                    @endif

                    @auth('web')
                        <a href="{{ route('account.index') }}" class="font-medium text-slate-200 transition hover:text-sky-400">{{ __('My Account') }}</a>
                    @else
                        <a href="{{ route('login') }}" class="font-medium text-slate-200 transition hover:text-sky-400">{{ __('Sign in') }}</a>
                    @endauth

                    <a href="{{ route('cart.index') }}" class="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-3.5 py-1.5 text-xs font-bold text-white shadow-md shadow-sky-500/25 transition hover:from-sky-400 hover:to-indigo-500">
                        <span>{{ __('Cart') }}</span>
                        <span class="rounded-md bg-white/20 px-1.5 py-0.5 text-[11px] font-extrabold">{{ $cartCount }}</span>
                    </a>
                </nav>
            </div>

            {{-- Main menu (内容管理 → 导航菜单): up to three levels. A top-level item set to "分类大菜单"
                 opens a full-width panel (categories on the left, their sub-categories on the right). --}}
            @if ($mainMenu !== [])
                <nav aria-label="{{ __('Main') }}" class="hidden border-t border-white/10 bg-slate-900/90 md:block">
                    <ul class="relative mx-auto flex max-w-7xl flex-wrap gap-x-6 px-4 text-sm">
                        @foreach ($mainMenu as $level1)
                            @php
                                $active1 = \App\Support\MainMenu::isActive($level1);
                                $mega = ($level1['dropdown'] ?? 'list') === 'mega' && $level1['children'] !== [];
                                // Last items open their dropdowns to the left so they stay on screen.
                                $openLeft = $loop->count > 3 && $loop->remaining < 2;
                            @endphp
                            <li @class(['group/l1', 'relative' => ! $mega])>
                                <a href="{{ $level1['url'] }}"
                                   @if ($active1) aria-current="page" @endif
                                   @if ($level1['new_tab']) target="_blank" rel="noopener" @endif
                                   @if ($level1['children'] !== []) aria-haspopup="true" @endif
                                   @class(['flex items-center gap-1 py-2.5 text-xs font-semibold tracking-wide transition hover:text-sky-400', 'text-sky-400' => $active1, 'text-slate-300' => ! $active1])>
                                    {{ $level1['label'] }}
                                    @if ($level1['children'] !== [])
                                        <svg class="h-3 w-3 opacity-60" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                                    @endif
                                </a>

                                @if ($mega)
                                    @include('storefront.partials.mega-menu', ['node' => $level1])
                                @elseif ($level1['children'] !== [])
                                    <ul @class(['invisible absolute top-full z-20 min-w-52 rounded-xl border border-slate-200/80 bg-white py-2 text-slate-800 shadow-xl group-focus-within/l1:visible group-hover/l1:visible', 'right-0' => $openLeft, 'left-0' => ! $openLeft])>
                                        @foreach ($level1['children'] as $level2)
                                            @php $active2 = \App\Support\MainMenu::isActive($level2); @endphp
                                            <li class="group/l2 relative">
                                                <a href="{{ $level2['url'] }}"
                                                   @if ($active2) aria-current="page" @endif
                                                   @if ($level2['new_tab']) target="_blank" rel="noopener" @endif
                                                   @class(['flex items-center justify-between gap-3 px-4 py-2 text-xs font-medium transition hover:bg-sky-50 hover:text-sky-600', 'text-sky-600' => $active2])>
                                                    {{ $level2['label'] }}
                                                    @if ($level2['children'] !== [])
                                                        <svg @class(['h-3 w-3 opacity-50', 'rotate-180' => $openLeft]) fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                                                    @endif
                                                </a>

                                                @if ($level2['children'] !== [])
                                                    <ul @class(['invisible absolute -top-2 z-30 min-w-52 rounded-xl border border-slate-200/80 bg-white py-2 shadow-xl group-focus-within/l2:visible group-hover/l2:visible', 'right-full' => $openLeft, 'left-full' => ! $openLeft])>
                                                        @foreach ($level2['children'] as $level3)
                                                            @php $active3 = \App\Support\MainMenu::isActive($level3); @endphp
                                                            <li>
                                                                <a href="{{ $level3['url'] }}"
                                                                   @if ($active3) aria-current="page" @endif
                                                                   @if ($level3['new_tab']) target="_blank" rel="noopener" @endif
                                                                   @class(['block px-4 py-2 text-xs font-medium transition hover:bg-sky-50 hover:text-sky-600', 'text-sky-600' => $active3])>
                                                                    {{ $level3['label'] }}
                                                                </a>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </nav>

                {{-- Phones: the same menu as an accordion behind the menu button. --}}
                <nav id="mobile-menu" aria-label="{{ __('Main') }}" x-show="menuOpen" x-cloak class="max-h-[75vh] overflow-y-auto border-t border-white/10 bg-slate-900 md:hidden">
                    <ul class="divide-y divide-white/5 px-4 py-2 text-sm">
                        @foreach ($mainMenu as $level1)
                            <li x-data="{ open: false }">
                                <div class="flex items-center justify-between">
                                    <a href="{{ $level1['url'] }}"
                                       @if (\App\Support\MainMenu::isActive($level1)) aria-current="page" @endif
                                       @if ($level1['new_tab']) target="_blank" rel="noopener" @endif
                                       class="block flex-1 py-3 font-semibold text-slate-200 aria-[current=page]:text-sky-400">{{ $level1['label'] }}</a>
                                    @if ($level1['children'] !== [])
                                        <button type="button" @click="open = ! open" :aria-expanded="open" class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-400 hover:bg-white/10" aria-label="{{ __('Show :name', ['name' => $level1['label']]) }}">
                                            <svg class="h-4 w-4 transition" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                                        </button>
                                    @endif
                                </div>

                                @if ($level1['children'] !== [])
                                    <ul x-show="open" x-cloak class="mb-2 space-y-0.5 border-l border-white/10 pl-3">
                                        @foreach ($level1['children'] as $level2)
                                            <li x-data="{ open: false }">
                                                <div class="flex items-center justify-between">
                                                    <a href="{{ $level2['url'] }}"
                                                       @if (\App\Support\MainMenu::isActive($level2)) aria-current="page" @endif
                                                       @if ($level2['new_tab']) target="_blank" rel="noopener" @endif
                                                       class="block flex-1 py-2 text-slate-300 aria-[current=page]:text-sky-400">{{ $level2['label'] }}</a>
                                                    @if ($level2['children'] !== [])
                                                        <button type="button" @click="open = ! open" :aria-expanded="open" class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-white/10" aria-label="{{ __('Show :name', ['name' => $level2['label']]) }}">
                                                            <svg class="h-3.5 w-3.5 transition" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                                                        </button>
                                                    @endif
                                                </div>

                                                @if ($level2['children'] !== [])
                                                    <ul x-show="open" x-cloak class="mb-1 border-l border-white/10 pl-3">
                                                        @foreach ($level2['children'] as $level3)
                                                            <li>
                                                                <a href="{{ $level3['url'] }}"
                                                                   @if (\App\Support\MainMenu::isActive($level3)) aria-current="page" @endif
                                                                   @if ($level3['new_tab']) target="_blank" rel="noopener" @endif
                                                                   class="block py-1.5 text-xs text-slate-400 aria-[current=page]:text-sky-400">{{ $level3['label'] }}</a>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </nav>
            @endif
        </header>

        <main class="flex-1">
            @if (session('compare_status'))
                <div role="status" class="mx-auto mt-4 flex max-w-7xl items-center justify-between gap-3 px-4">
                    <p class="w-full rounded-xl border border-sky-200 bg-sky-50 px-4 py-2.5 text-sm text-sky-800">
                        {{ session('compare_status') }}
                        <a href="{{ route('compare.index') }}" class="ml-2 font-semibold underline">{{ __('View comparison') }}</a>
                    </p>
                </div>
            @endif

            {{ $slot }}
        </main>

        <footer class="mt-16 border-t border-slate-800 bg-slate-950 text-slate-400">
            <div class="mx-auto grid max-w-7xl gap-10 px-4 py-12 text-sm md:grid-cols-[minmax(0,1.2fr)_minmax(0,2fr)]">
                <div>
                    <div class="mb-3 flex items-center gap-2">
                        @if ($logoUrl)
                            <img src="{{ $logoUrl }}" alt="{{ config('app.name') }}" class="h-8 w-auto max-w-[160px] object-contain">
                        @else
                            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-gradient-to-tr from-sky-500 to-indigo-600 text-xs font-black text-white">L</span>
                            <span class="font-bold text-white">{{ config('app.name') }}</span>
                        @endif
                    </div>

                    @if ($footerAbout = $layout->footerAbout())
                        <p class="mb-4 max-w-sm whitespace-pre-line text-xs leading-relaxed text-slate-400">{{ $footerAbout }}</p>
                    @endif

                    @if ($layout->showsContact() && ($store->get('contact_email') || $store->get('phone') || $store->get('address')))
                        <address class="mb-4 not-italic text-xs leading-relaxed text-slate-400">
                            @if ($store->get('address'))
                                <span class="block whitespace-pre-line">{{ $store->get('address') }}</span>
                            @endif
                            @if ($store->get('contact_email'))
                                <a href="mailto:{{ $store->get('contact_email') }}" class="mt-1 block text-sky-400 hover:underline">{{ $store->get('contact_email') }}</a>
                            @endif
                            @if ($store->get('phone'))
                                <span class="mt-0.5 block">{{ $store->get('phone') }}</span>
                            @endif
                        </address>
                    @endif

                    @if (($socialLinks = $layout->socialLinks()) !== [])
                        <ul class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('Follow us') }}">
                            @foreach ($socialLinks as $network => $social)
                                <li>
                                    <a href="{{ $social['url'] }}" target="_blank" rel="noopener" aria-label="{{ $social['name'] }}" title="{{ $social['name'] }}"
                                       class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/5 text-slate-300 transition hover:bg-sky-500 hover:text-white">
                                        <x-social-icon :network="$network" class="h-4 w-4" />
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <p class="text-xs text-slate-500">
                        {{ $layout->copyright() }}
                        @if ($analytics->measurementId())
                            <a href="#" data-cookie-settings hidden class="ml-3 hover:text-sky-400">Cookie settings</a>
                        @endif
                    </p>
                </div>

                @if ($footerColumns !== [])
                    <nav aria-label="{{ __('Store information') }}" class="grid gap-8 sm:grid-cols-3">
                        @foreach ($footerColumns as $group => $columnPages)
                            <div>
                                <h2 class="mb-3 text-xs font-bold tracking-wider text-slate-200 uppercase">{{ $layout->footerTitle($group) }}</h2>
                                <ul class="space-y-2">
                                    @foreach ($columnPages as $footerPage)
                                        <li><a href="{{ route('pages.show', $footerPage) }}" class="transition hover:text-sky-400">{{ $footerPage->localized('title') }}</a></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </nav>
                @endif
            </div>
        </footer>

        @if ($gaId = $analytics->measurementId())
            {{-- Analytics cookies need consent: Google Analytics only loads after "Accept". --}}
            <div id="cookie-consent" hidden role="dialog" aria-labelledby="cookie-consent-title" class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white px-4 py-4 text-sm shadow-lg">
                <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
                    <p>
                        <strong id="cookie-consent-title">Cookies.</strong>
                        {{ __('We use essential cookies to run the store. With your permission we also use Google Analytics cookies to understand how the store is used.') }}
                        @if ($privacyUrl = \App\Models\Page::urlFor(\App\Models\Page::PRIVACY))
                            <a href="{{ $privacyUrl }}" class="text-sky-600 underline">{{ __('Privacy Policy') }}</a>
                        @endif
                    </p>
                    <div class="flex gap-2">
                        <button type="button" data-consent="denied" class="rounded-lg border border-slate-300 px-4 py-1.5">{{ __('Reject') }}</button>
                        <button type="button" data-consent="granted" class="rounded-lg bg-slate-900 px-4 py-1.5 text-white">{{ __('Accept') }}</button>
                    </div>
                </div>
            </div>
            <script>
                window.dataLayer = window.dataLayer || [];
                function gtag() { dataLayer.push(arguments); }

                (function () {
                    var id = @json($gaId);
                    var events = @json($analytics->events());
                    var banner = document.getElementById('cookie-consent');
                    var loaded = false;

                    function load() {
                        if (loaded) return;
                        loaded = true;
                        gtag('js', new Date());
                        gtag('config', id);
                        events.forEach(function (e) { gtag('event', e.event, e.params); });
                        var script = document.createElement('script');
                        script.async = true;
                        script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
                        document.head.appendChild(script);
                    }

                    function removeAnalyticsCookies() {
                        document.cookie.split(';').forEach(function (cookie) {
                            var name = cookie.split('=')[0].trim();
                            if (name.indexOf('_ga') === 0) {
                                document.cookie = name + '=; Max-Age=0; path=/';
                                document.cookie = name + '=; Max-Age=0; path=/; domain=.' + location.hostname.replace(/^www\./, '');
                            }
                        });
                    }

                    var choice = null;
                    try { choice = localStorage.getItem('analytics-consent'); } catch (e) {}

                    if (choice === 'granted') {
                        load();
                    } else if (choice !== 'denied') {
                        banner.hidden = false;
                    }

                    banner.querySelectorAll('[data-consent]').forEach(function (button) {
                        button.addEventListener('click', function () {
                            var value = button.getAttribute('data-consent');
                            try { localStorage.setItem('analytics-consent', value); } catch (e) {}
                            banner.hidden = true;
                            if (value === 'granted') {
                                load();
                            } else {
                                removeAnalyticsCookies();
                            }
                        });
                    });

                    document.querySelectorAll('[data-cookie-settings]').forEach(function (link) {
                        link.hidden = false;
                        link.addEventListener('click', function (event) {
                            event.preventDefault();
                            banner.hidden = false;
                        });
                    });
                })();
            </script>
        @else
            {{-- Only essential cookies are used, so this is a notice, not a consent prompt. --}}
            <div id="cookie-notice" hidden class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white px-4 py-3 text-sm shadow-lg">
                <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
                    <p>
                        {{ __('We use essential cookies only, to keep you signed in and remember your cart.') }}
                        @if ($privacyUrl = \App\Models\Page::urlFor(\App\Models\Page::PRIVACY))
                            <a href="{{ $privacyUrl }}" class="text-sky-600 underline">{{ __('Privacy Policy') }}</a>
                        @endif
                    </p>
                    <button type="button" id="cookie-notice-ok" class="rounded-lg bg-slate-900 px-4 py-1.5 text-white">{{ __('OK') }}</button>
                </div>
            </div>
            <script>
                (function () {
                    var notice = document.getElementById('cookie-notice');
                    try {
                        if (localStorage.getItem('cookie-notice-seen')) return;
                    } catch (e) {
                        return;
                    }
                    notice.hidden = false;
                    document.getElementById('cookie-notice-ok').addEventListener('click', function () {
                        localStorage.setItem('cookie-notice-seen', '1');
                        notice.hidden = true;
                    });
                })();
            </script>
        @endif

        <x-service-widget />
    </body>
</html>
