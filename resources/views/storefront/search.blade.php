<x-layouts.storefront :title="$term !== '' ? __('Search').': '.$term : __('Search')" :noindex="true">
    <div class="mx-auto max-w-7xl px-4 py-8">
        <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">
            @if ($term !== '')
                {{ __('Search results for ":query"', ['query' => $term]) }}
            @else
                {{ __('Search') }}
            @endif
        </h1>

        @if ($products !== null)
            <x-spec-filters :options="$filterOptions" :filters="$filters" class="mt-6" />
        @endif

        @if ($products === null)
            <p class="mt-6 text-slate-500">{{ __('Enter a keyword to search products.') }}</p>
        @elseif ($products->isEmpty())
            <p class="mt-6 text-slate-500">{{ __('No products found.') }}</p>
        @else
            <div class="mt-8 flex items-center justify-between">
                <p class="text-xs font-medium text-slate-500">{{ $products->total() }} {{ __('Products') }}</p>
                <x-sort-select :sort="$sort" :options="$sortOptions" />
            </div>

            <x-product-grid :products="$products" class="mt-6" />

            <div class="mt-10">{{ $products->links() }}</div>
        @endif
    </div>
</x-layouts.storefront>
