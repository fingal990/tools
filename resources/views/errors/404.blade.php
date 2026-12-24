<x-layouts.storefront title="Page not found" :noindex="true">
    <div class="mx-auto max-w-xl px-4 py-24 text-center">
        <p class="text-sm font-semibold text-indigo-600">404</p>
        <h1 class="mt-2 text-3xl font-bold">We could not find that page</h1>
        <p class="mt-4 text-gray-600">The product may no longer be available, or the link may be wrong.</p>
        <form action="{{ route('search') }}" method="get" class="mx-auto mt-8 flex max-w-sm gap-2">
            <label for="not-found-search" class="sr-only">Search products</label>
            <input id="not-found-search" type="search" name="q" placeholder="Search products" class="flex-1 rounded-md border border-gray-300 px-3 py-2">
            <x-form.button>Search</x-form.button>
        </form>
        <a href="{{ route('home') }}" class="mt-6 inline-block text-indigo-600 hover:underline">Go to the home page</a>
    </div>
</x-layouts.storefront>
