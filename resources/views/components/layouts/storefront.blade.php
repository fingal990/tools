@props(['title' => null, 'description' => null, 'image' => null, 'type' => 'website', 'noindex' => false])

@php($pageTitle = ($title ? $title.' | ' : '').config('app.name'))
@php($canonical = url()->current().(request()->integer('page') > 1 ? '?page='.request()->integer('page') : ''))

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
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
    <body class="flex min-h-screen flex-col bg-white text-gray-900 antialiased">
        <header class="border-b border-gray-200">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-4 px-4 py-4">
                <a href="{{ route('home') }}" class="text-xl font-semibold">{{ config('app.name') }}</a>

                <form action="{{ route('search') }}" method="get" role="search" class="order-last w-full sm:order-none sm:ml-8 sm:w-auto sm:flex-1">
                    <label for="site-search" class="sr-only">Search products</label>
                    <input
                        id="site-search"
                        type="search"
                        name="q"
                        value="{{ request()->routeIs('search') ? request('q') : '' }}"
                        placeholder="Search products"
                        class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none"
                    >
                </form>

                <nav class="ml-auto flex items-center gap-6 text-sm">
                    @if ($currencies->available() !== [])
                        <form method="post" action="{{ route('currency') }}">
                            @csrf
                            <label for="currency-switcher" class="sr-only">Show prices in</label>
                            <select id="currency-switcher" name="currency" onchange="this.form.submit()" class="rounded-md border border-gray-300 py-1 pl-2 pr-7 text-sm">
                                <option value="">{{ config('shop.currency') }}</option>
                                @foreach ($currencies->available() as $code => $currencyName)
                                    <option value="{{ $code }}" @selected($currencies->selected() === $code)>≈ {{ $code }}</option>
                                @endforeach
                            </select>
                            <noscript><button type="submit">Go</button></noscript>
                        </form>
                    @endif
                    @auth('web')
                        <a href="{{ route('account.index') }}" class="hover:text-indigo-600">My Account</a>
                    @else
                        <a href="{{ route('login') }}" class="hover:text-indigo-600">Sign in</a>
                    @endauth
                    <a href="{{ route('cart.index') }}" class="font-medium hover:text-indigo-600">Cart ({{ $cartCount }})</a>
                </nav>
            </div>

            @if ($navCategories->isNotEmpty())
                <nav aria-label="Categories" class="border-t border-gray-100">
                    <ul class="mx-auto flex max-w-7xl flex-wrap gap-x-6 px-4 text-sm">
                        @foreach ($navCategories as $navCategory)
                            <li class="group relative">
                                <a href="{{ route('categories.show', $navCategory) }}" class="block py-3 font-medium hover:text-indigo-600">
                                    {{ $navCategory->name }}
                                </a>

                                @if ($navCategory->children->isNotEmpty())
                                    <ul class="invisible absolute left-0 z-10 min-w-48 rounded-md border border-gray-200 bg-white py-2 shadow-lg group-focus-within:visible group-hover:visible">
                                        @foreach ($navCategory->children as $child)
                                            <li>
                                                <a href="{{ route('categories.show', $child) }}" class="block px-4 py-2 hover:bg-gray-50">{{ $child->name }}</a>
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

        <footer class="border-t border-gray-200 bg-gray-50">
            <div class="mx-auto flex max-w-7xl flex-wrap justify-between gap-6 px-4 py-8 text-sm text-gray-500">
                <div>
                    @if ($footerPages->isNotEmpty())
                        <nav aria-label="Store information" class="mb-3">
                            <ul class="flex flex-wrap gap-x-5 gap-y-1">
                                @foreach ($footerPages as $footerPage)
                                    <li><a href="{{ route('pages.show', $footerPage) }}" class="hover:text-indigo-600">{{ $footerPage->title }}</a></li>
                                @endforeach
                            </ul>
                        </nav>
                    @endif
                    <p>
                        &copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.
                        @if ($analytics->measurementId())
                            <a href="#" data-cookie-settings hidden class="ml-3 hover:text-indigo-600">Cookie settings</a>
                        @endif
                    </p>
                </div>

                @if ($store->get('contact_email') || $store->get('phone') || $store->get('address'))
                    <address class="not-italic">
                        @if ($store->get('address'))
                            <span class="block whitespace-pre-line">{{ $store->get('address') }}</span>
                        @endif
                        @if ($store->get('contact_email'))
                            <a href="mailto:{{ $store->get('contact_email') }}" class="block hover:text-indigo-600">{{ $store->get('contact_email') }}</a>
                        @endif
                        @if ($store->get('phone'))
                            <span class="block">{{ $store->get('phone') }}</span>
                        @endif
                    </address>
                @endif
            </div>
        </footer>

        @if ($gaId = $analytics->measurementId())
            {{-- Analytics cookies need consent: Google Analytics only loads after "Accept". --}}
            <div id="cookie-consent" hidden role="dialog" aria-labelledby="cookie-consent-title" class="fixed inset-x-0 bottom-0 z-20 border-t border-gray-200 bg-white px-4 py-4 text-sm shadow-lg">
                <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
                    <p>
                        <strong id="cookie-consent-title">Cookies.</strong>
                        We use essential cookies to run the store. With your permission we also use Google Analytics cookies to understand how the store is used.
                        @if ($privacyUrl = \App\Models\Page::urlFor(\App\Models\Page::PRIVACY))
                            <a href="{{ $privacyUrl }}" class="text-indigo-600 underline">Privacy Policy</a>
                        @endif
                    </p>
                    <div class="flex gap-2">
                        <button type="button" data-consent="denied" class="rounded-md border border-gray-300 px-4 py-1.5">Reject</button>
                        <button type="button" data-consent="granted" class="rounded-md bg-gray-900 px-4 py-1.5 text-white">Accept</button>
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
            <div id="cookie-notice" hidden class="fixed inset-x-0 bottom-0 z-20 border-t border-gray-200 bg-white px-4 py-3 text-sm shadow-lg">
                <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3">
                    <p>
                        We use essential cookies only, to keep you signed in and remember your cart.
                        @if ($privacyUrl = \App\Models\Page::urlFor(\App\Models\Page::PRIVACY))
                            <a href="{{ $privacyUrl }}" class="text-indigo-600 underline">Privacy Policy</a>
                        @endif
                    </p>
                    <button type="button" id="cookie-notice-ok" class="rounded-md bg-gray-900 px-4 py-1.5 text-white">OK</button>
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
