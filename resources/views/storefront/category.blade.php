<x-layouts.storefront
    :title="$category->meta_title ?: $category->name"
    :description="$category->meta_description ?: $category->description"
>
    <div class="mx-auto max-w-7xl px-4 py-8">
        <x-breadcrumbs :items="$breadcrumbs" :current="$category->name" />

        <h1 class="mt-4 text-3xl font-bold">{{ $category->name }}</h1>

        @if ($category->description)
            <p class="mt-2 max-w-3xl text-gray-600">{{ $category->description }}</p>
        @endif

        @if ($subcategories->isNotEmpty())
            <ul class="mt-6 flex flex-wrap gap-2">
                @foreach ($subcategories as $subcategory)
                    <li>
                        <a href="{{ route('categories.show', $subcategory) }}" class="inline-block rounded-full border border-gray-300 px-4 py-1 text-sm hover:border-indigo-500 hover:text-indigo-600">
                            {{ $subcategory->name }}
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($products->isEmpty())
            <p class="mt-12 text-gray-500">There are no products in this category yet.</p>
        @else
            <div class="mt-8 flex items-center justify-between">
                <p class="text-sm text-gray-500">{{ $products->total() }} {{ Str::plural('product', $products->total()) }}</p>
                <x-sort-select :sort="$sort" :options="$sortOptions" />
            </div>

            <x-product-grid :products="$products" class="mt-6" />

            <div class="mt-10">{{ $products->links() }}</div>
        @endif
    </div>
</x-layouts.storefront>
