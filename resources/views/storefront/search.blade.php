<x-layouts.storefront :title="$term !== '' ? 'Search: '.$term : 'Search'" :noindex="true">
    <div class="mx-auto max-w-7xl px-4 py-8">
        <h1 class="text-3xl font-bold">
            @if ($term !== '')
                Results for “{{ $term }}”
            @else
                Search
            @endif
        </h1>

        @if ($products === null)
            <p class="mt-6 text-gray-500">Enter a product name or keyword in the search box above.</p>
        @elseif ($products->isEmpty())
            <p class="mt-6 text-gray-500">No products match your search. Try a different keyword.</p>
        @else
            <div class="mt-8 flex items-center justify-between">
                <p class="text-sm text-gray-500">{{ $products->total() }} {{ Str::plural('result', $products->total()) }}</p>
                <x-sort-select :sort="$sort" :options="$sortOptions" />
            </div>

            <x-product-grid :products="$products" class="mt-6" />

            <div class="mt-10">{{ $products->links() }}</div>
        @endif
    </div>
</x-layouts.storefront>
