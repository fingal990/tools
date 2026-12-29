@props(['title'])

<x-layouts.storefront :title="$title" :noindex="true">
    <div class="mx-auto max-w-7xl px-4 py-8">
        <div class="grid gap-8 md:grid-cols-4">
            <nav aria-label="Account" class="md:col-span-1">
                <ul class="space-y-1 text-sm">
                    @foreach ([
                        'account.index' => 'Overview',
                        'account.orders.index' => 'Orders',
                        'account.quotes' => 'Quotations',
                        'account.wishlist' => 'Wishlist',
                        'account.profile.edit' => 'Profile & password',
                        'account.addresses.index' => 'Addresses',
                    ] as $route => $label)
                        <li>
                            <a
                                href="{{ route($route) }}"
                                @class([
                                    'block rounded-md px-3 py-2',
                                    'bg-gray-100 font-medium' => request()->routeIs($route) || ($route === 'account.addresses.index' && request()->routeIs('account.addresses.*')),
                                    'hover:bg-gray-50' => ! request()->routeIs($route),
                                ])
                            >{{ $label }}</a>
                        </li>
                    @endforeach
                    <li>
                        <form method="post" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full rounded-md px-3 py-2 text-left hover:bg-gray-50">Sign out</button>
                        </form>
                    </li>
                </ul>
            </nav>

            <div class="md:col-span-3">
                <h1 class="text-2xl font-bold">{{ $title }}</h1>
                <x-flash class="mt-4" />

                @if (auth('web')->user() && ! auth('web')->user()->hasVerifiedEmail())
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        <span>Please verify your email address. Check your inbox for the link.</span>
                        <form method="post" action="{{ route('verification.send') }}">
                            @csrf
                            <button type="submit" class="font-medium underline">Resend link</button>
                        </form>
                    </div>
                @endif

                <div class="mt-6">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </div>
</x-layouts.storefront>
