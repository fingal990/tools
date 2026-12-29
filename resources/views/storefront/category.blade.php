<x-layouts.storefront
    :title="$category->localized('meta_title') ?: $category->localized('name')"
    :description="$category->localized('meta_description') ?: $category->localized('description')"
    :keywords="$category->localized('meta_keywords')"
>
    <div class="mx-auto max-w-7xl px-4 py-8">
        <x-breadcrumbs :items="$breadcrumbs" :current="$category->localized('name')" />

        <div class="mt-4 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $category->localized('name') }}</h1>

            @if ($category->localized('description'))
                <p class="mt-2 max-w-3xl text-sm text-slate-600">{{ $category->localized('description') }}</p>
            @endif

            @if ($subcategories->isNotEmpty())
                <ul class="mt-5 flex flex-wrap gap-2">
                    @foreach ($subcategories as $subcategory)
                        <li>
                            <a href="{{ route('categories.show', $subcategory) }}" class="inline-block rounded-xl border border-slate-200 bg-slate-50 px-4 py-1.5 text-xs font-semibold text-slate-700 transition hover:border-sky-400 hover:bg-sky-50 hover:text-sky-600">
                                {{ $subcategory->localized('name') }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <x-spec-filters :options="$filterOptions" :filters="$filters" class="mt-6" />

        @if ($products->isEmpty())
            <p class="mt-12 text-center text-slate-500">
                {{ collect($filters)->flatten()->isNotEmpty() ? __('No products match these filters.') : __('No products in this category yet.') }}
            </p>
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
