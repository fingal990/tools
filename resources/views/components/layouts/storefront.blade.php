@props(['title' => null, 'description' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ? $title.' | ' : '' }}{{ config('app.name') }}</title>
        <meta name="description" content="{{ $description ?? config('app.name') }}">
        <link rel="canonical" href="{{ url()->current() }}">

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
                <p>&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>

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
    </body>
</html>
