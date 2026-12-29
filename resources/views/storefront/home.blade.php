<x-layouts.storefront :title="$seo['title']" :full-title="(bool) $seo['title']" :keywords="$seo['keywords']" :description="$seo['description']">
    <x-slot:head>
        <script type="application/ld+json">@json($organization)</script>
    </x-slot:head>

    <x-flash class="mx-auto mt-4 max-w-7xl" />

    @if ($banners->isNotEmpty())
        @include('storefront.partials.banner-carousel', ['banners' => $banners])
    @else
    <section class="relative overflow-hidden bg-gradient-to-br from-slate-950 via-[#0b1220] to-sky-950 text-white">
        @if ($hero['image'])
            {{-- Background from 店铺设置 → 首页装修, darkened so the text stays readable. --}}
            <img src="{{ $hero['image'] }}" alt="" class="pointer-events-none absolute inset-0 h-full w-full object-cover" fetchpriority="high">
            <div class="pointer-events-none absolute inset-0 bg-slate-950/70"></div>
        @else
            <div class="tech-grid-bg pointer-events-none absolute inset-0"></div>
            <div class="pointer-events-none absolute -left-24 top-0 h-80 w-80 rounded-full bg-sky-500/20 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 right-0 h-96 w-96 rounded-full bg-indigo-600/25 blur-3xl"></div>
        @endif

        <div class="relative mx-auto max-w-7xl px-4 py-20 sm:py-28 text-center">
            <div class="inline-flex items-center gap-2 rounded-full border border-sky-400/30 bg-sky-500/10 px-4 py-1.5 text-xs font-bold tracking-wider text-sky-300 uppercase">
                <span class="h-1.5 w-1.5 rounded-full bg-sky-400 animate-pulse"></span>
                <span>{{ $hero['badge'] }}</span>
            </div>

            <h1 class="mt-6 text-4xl font-extrabold tracking-tight text-white sm:text-6xl">
                {{ $hero['title'] }}
            </h1>

            <p class="mx-auto mt-5 max-w-2xl text-base text-slate-300 sm:text-lg">
                {{ $hero['subtitle'] }}
            </p>

            <div class="mt-9 flex flex-wrap items-center justify-center gap-4">
                <a
                    href="{{ $hero['button_link'] }}"
                    class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-sky-500/30 transition hover:from-sky-400 hover:to-indigo-500"
                >
                    <span>{{ $hero['button_text'] }}</span>
                    <span>→</span>
                </a>
                @if ($featured->isNotEmpty())
                    <a
                        href="#featured"
                        class="inline-flex items-center gap-2 rounded-xl border border-white/15 bg-white/5 px-6 py-3 text-sm font-bold text-white backdrop-blur transition hover:bg-white/10"
                    >
                        <span>{{ __('Featured Collection') }}</span>
                    </a>
                @endif
            </div>
        </div>
    </section>
    @endif

    @if ($features !== [])
        <section @class(['relative z-10 mx-auto max-w-7xl px-4', '-mt-8' => $banners->isEmpty(), 'mt-8' => $banners->isNotEmpty()])>
            <div @class(['grid gap-4 sm:grid-cols-2', 'lg:grid-cols-4' => count($features) === 4, 'lg:grid-cols-3' => count($features) === 3])>
                @foreach ($features as $feature)
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        @if (filled($feature['label']))
                            <div @class(['text-xs font-bold', ['text-sky-600', 'text-indigo-600', 'text-emerald-600', 'text-amber-600'][$loop->index % 4]])>{{ $feature['label'] }}</div>
                        @endif
                        <h2 class="mt-1 text-sm font-bold text-slate-900">{{ $feature['title'] }}</h2>
                        @if (filled($feature['text']))
                            <p class="mt-1 text-xs text-slate-500">{{ $feature['text'] }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="mx-auto max-w-7xl space-y-16 px-4 py-12">
        @if ($featured->isNotEmpty())
            <section id="featured">
                <div class="mb-6 flex items-center justify-between">
                    <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">{{ __('Featured products') }}</h2>
                </div>
                <x-product-grid :products="$featured" />
            </section>
        @endif

        @if ($recent->isNotEmpty())
            <section>
                <h2 class="mb-6 text-2xl font-extrabold tracking-tight text-slate-900">{{ __('Recently viewed') }}</h2>
                <x-product-grid :products="$recent" />
            </section>
        @endif

        @if ($newArrivals->isNotEmpty())
            <section id="new-arrivals">
                <h2 class="mb-6 text-2xl font-extrabold tracking-tight text-slate-900">{{ __('New arrivals') }}</h2>
                <x-product-grid :products="$newArrivals" />
            </section>
        @elseif ($showsNew)
            <p class="text-center text-slate-500">{{ __('Our catalog is coming soon.') }}</p>
        @endif

        @if ($projects->isNotEmpty())
            <section id="projects" aria-labelledby="projects-title">
                <div class="mb-6 flex items-center justify-between gap-4">
                    <h2 id="projects-title" class="text-2xl font-extrabold tracking-tight text-slate-900">{{ __('Project cases') }}</h2>
                    <a href="{{ route('projects.index') }}" class="text-sm font-bold text-sky-600 transition hover:text-sky-500">{{ __('View all') }} →</a>
                </div>
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($projects as $project)
                        <x-project-card :case="$project" />
                    @endforeach
                </div>
            </section>
        @endif

        @if ($latestPosts->isNotEmpty())
            <section id="latest-posts" aria-labelledby="latest-posts-title">
                <div class="mb-6 flex items-center justify-between gap-4">
                    <h2 id="latest-posts-title" class="text-2xl font-extrabold tracking-tight text-slate-900">{{ __('From the blog') }}</h2>
                    <a href="{{ route('blog.index') }}" class="text-sm font-bold text-sky-600 transition hover:text-sky-500">{{ __('View all') }} →</a>
                </div>
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($latestPosts as $post)
                        <x-blog-card :post="$post" />
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-layouts.storefront>
