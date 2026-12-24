<x-layouts.storefront>
    <x-flash class="mx-auto mt-4 max-w-7xl" />

    <section class="bg-gray-50">
        <div class="mx-auto max-w-7xl px-4 py-20 text-center">
            <h1 class="text-4xl font-bold tracking-tight sm:text-5xl">Welcome to {{ config('app.name') }}</h1>
            <p class="mt-4 text-lg text-gray-600">Quality products, shipped worldwide.</p>
        </div>
    </section>

    <div class="mx-auto max-w-7xl space-y-16 px-4 py-12">
        @if ($featured->isNotEmpty())
            <section>
                <h2 class="mb-6 text-2xl font-semibold">Featured products</h2>
                <x-product-grid :products="$featured" />
            </section>
        @endif

        @if ($recent->isNotEmpty())
            <section>
                <h2 class="mb-6 text-2xl font-semibold">Recently viewed</h2>
                <x-product-grid :products="$recent" />
            </section>
        @endif

        @if ($newArrivals->isNotEmpty())
            <section>
                <h2 class="mb-6 text-2xl font-semibold">New arrivals</h2>
                <x-product-grid :products="$newArrivals" />
            </section>
        @else
            <p class="text-center text-gray-500">Our catalog is coming soon.</p>
        @endif
    </div>
</x-layouts.storefront>
