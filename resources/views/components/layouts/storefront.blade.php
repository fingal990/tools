@props(['title' => null, 'description' => null, 'image' => null, 'type' => 'website', 'noindex' => false])

@php($pageTitle = ($title ? $title.' | ' : '').config('app.name'))
@php($canonical = url()->current().(request()->integer('page') > 1 ? '?page='.request()->integer('page') : ''))
@php($currentLocale = app()->getLocale())

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $currentLocale) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $pageTitle }}</title>
        <meta name="description" content="{{ Str::limit(strip_tags($description ?? config('app.name')), 160) }}">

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

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        {{ $head ?? '' }}
    </head>
    <body class="flex min-h-screen flex-col bg-slate-50/70 text-slate-900 antialiased selection:bg-sky-500 selection:text-white">
        <header class="sticky top-0 z-30 border-b border-white/10 bg-slate-950/95 text-slate-100 backdrop-blur-md">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-4 px-4 py-3.5">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-tr from-sky-500 to-indigo-600 text-sm font-black text-white shadow-lg shadow-sky-500/30">
                        L
                    </span>
                    <span class="text-lg font-extrabold tracking-tight text-white">{{ config('app.name') }}</span>
                </a>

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

                <nav class="ml-auto flex items-center gap-3 sm:gap-5 text-sm">
                    <form method="post" action="{{ route('locale') }}">
                        @csrf
                        <label for="locale-switcher" class="sr-only">{{ __('Language') }}</label>
                        <select
                            id="locale-switcher"
                            name="locale"
                            onchange="this.form.submit()"
                            class="rounded-lg border border-white/15 bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-slate-200 transition hover:border-sky-400 focus:border-sky-400 focus:outline-none"
                        >
                            <option value="en" @selected($currentLocale === 'en')>English</option>
                            <option value="zh_CN" @selected($currentLocale === 'zh_CN')>中文</option>
                        </select>
                    </form>

                    @if ($currencies->available() !== [])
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

                    <a href="{{ route('blog.index') }}" @if (request()->routeIs('blog.*')) aria-current="page" @endif
                       @class(['font-medium transition hover:text-sky-400', 'text-sky-400' => request()->routeIs('blog.*'), 'text-slate-200' => ! request()->routeIs('blog.*')])>{{ __('Blog') }}</a>

                    @foreach ($headerPages as $headerPage)
                        @php($onPage = request()->routeIs('pages.show') && request()->route('page')?->is($headerPage))
                        <a href="{{ route('pages.show', $headerPage) }}" @if ($onPage) aria-current="page" @endif
                           @class(['hidden font-medium transition hover:text-sky-400 md:inline', 'text-sky-400' => $onPage, 'text-slate-200' => ! $onPage])>{{ $headerPage->localized('title') }}</a>
                    @endforeach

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

            @if ($navCategories->isNotEmpty())
                <nav aria-label="Categories" class="border-t border-white/10 bg-slate-900/90">
                    <ul class="mx-auto flex max-w-7xl flex-wrap gap-x-6 px-4 text-sm">
                        @foreach ($navCategories as $navCategory)
                            <li class="group relative">
                                <a href="{{ route('categories.show', $navCategory) }}" class="block py-2.5 text-xs font-semibold tracking-wide text-slate-300 transition hover:text-sky-400">
                                    {{ $navCategory->localized('name') }}
                                </a>

                                @if ($navCategory->children->isNotEmpty())
                                    <ul class="invisible absolute left-0 z-20 min-w-48 rounded-xl border border-slate-200/80 bg-white py-2 text-slate-800 shadow-xl group-focus-within:visible group-hover:visible">
                                        @foreach ($navCategory->children as $child)
                                            <li>
                                                <a href="{{ route('categories.show', $child) }}" class="block px-4 py-2 text-xs font-medium transition hover:bg-sky-50 hover:text-sky-600">
                                                    {{ $child->localized('name') }}
                                                </a>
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
            {{ $slot }}
        </main>

        <footer class="mt-16 border-t border-slate-800 bg-slate-950 text-slate-400">
            <div class="mx-auto grid max-w-7xl gap-10 px-4 py-12 text-sm md:grid-cols-[minmax(0,1.2fr)_minmax(0,2fr)]">
                <div>
                    <div class="mb-3 flex items-center gap-2">
                        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-gradient-to-tr from-sky-500 to-indigo-600 text-xs font-black text-white">L</span>
                        <span class="font-bold text-white">{{ config('app.name') }}</span>
                    </div>

                    @if ($store->get('contact_email') || $store->get('phone') || $store->get('address'))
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

                    <p class="text-xs text-slate-500">
                        &copy; {{ date('Y') }} {{ config('app.name') }}. {{ __('All rights reserved.') }}
                        @if ($analytics->measurementId())
                            <a href="#" data-cookie-settings hidden class="ml-3 hover:text-sky-400">Cookie settings</a>
                        @endif
                    </p>
                </div>

                @if ($footerColumns !== [])
                    <nav aria-label="{{ __('Store information') }}" class="grid gap-8 sm:grid-cols-3">
                        @foreach ($footerColumns as $group => $columnPages)
                            <div>
                                <h2 class="mb-3 text-xs font-bold tracking-wider text-slate-200 uppercase">{{ __(['service' => 'Customer service', 'company' => 'Company', 'legal' => 'Legal'][$group]) }}</h2>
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
    </body>
</html>
