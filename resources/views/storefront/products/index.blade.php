<x-layouts.storefront
    :title="$seo['title']"
    :full-title="$seo['full_title']"
    :description="$seo['description']"
    :keywords="$seo['keywords']"
    :image="$hero['image']"
>
    <section class="relative overflow-hidden bg-gradient-to-br from-slate-950 via-[#0b1220] to-sky-950 text-white">
        @if ($hero['image'])
            <img src="{{ $hero['image'] }}" alt="" class="pointer-events-none absolute inset-0 h-full w-full object-cover" fetchpriority="high">
            <div class="pointer-events-none absolute inset-0 bg-slate-950/70"></div>
        @else
            <div class="tech-grid-bg pointer-events-none absolute inset-0"></div>
            <div class="pointer-events-none absolute -right-24 -top-24 h-80 w-80 rounded-full bg-sky-500/20 blur-3xl"></div>
        @endif

        <div class="relative mx-auto max-w-7xl px-4 py-12 sm:py-16">
            <x-breadcrumbs :current="$hero['title']" dark />

            <h1 class="mt-4 text-3xl font-extrabold tracking-tight sm:text-5xl">{{ $hero['title'] }}</h1>

            @if ($hero['subtitle'])
                <p class="mt-4 max-w-2xl text-base text-slate-300">{{ $hero['subtitle'] }}</p>
            @endif

            @if ($hero['button_text'] && $hero['button_link'])
                <a href="{{ $hero['button_link'] }}"
                   class="mt-7 inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-sky-500/30 transition hover:from-sky-400 hover:to-indigo-500">
                    <span>{{ $hero['button_text'] }}</span>
                    <span aria-hidden="true">→</span>
                </a>
            @endif
        </div>
    </section>

    <div class="mx-auto max-w-7xl px-4 py-8">
        @if ($categories->isNotEmpty())
            <nav aria-label="{{ __('Categories') }}">
                <ul class="flex flex-wrap gap-2">
                    <li>
                        <a href="{{ route('products.index') }}" aria-current="page"
                           class="inline-block rounded-xl border border-sky-400 bg-sky-50 px-4 py-1.5 text-xs font-semibold text-sky-700">
                            {{ __('All products') }}
                        </a>
                    </li>
                    @foreach ($categories as $category)
                        <li>
                            <a href="{{ route('categories.show', $category) }}" class="inline-block rounded-xl border border-slate-200 bg-white px-4 py-1.5 text-xs font-semibold text-slate-700 transition hover:border-sky-400 hover:bg-sky-50 hover:text-sky-600">
                                {{ $category->localized('name') }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif

        <x-spec-filters :options="$filterOptions" :filters="$filters" class="mt-6" />

        @if ($products->isEmpty())
            <p class="mt-12 text-center text-slate-500">
                {{ collect($filters)->flatten()->isNotEmpty() ? __('No products match these filters.') : __('Our catalog is coming soon.') }}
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
