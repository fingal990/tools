@php
    $gallery = $case->gallery();
    $facts = array_filter([
        __('Application') => $case->application,
        __('Screen') => $case->screen_spec,
        __('Location') => collect([$case->location, $case->country ? config('countries.'.$case->country) : null])->filter()->implode(', '),
        __('Year') => $case->year,
    ]);
    $jsonLd = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => $case->title,
        'description' => $case->excerpt(),
        'image' => array_column($gallery, 'url') ?: null,
        'dateModified' => $case->updated_at?->toAtomString(),
        'publisher' => ['@type' => 'Organization', 'name' => config('app.name')],
    ]);
@endphp
<x-layouts.storefront
    :title="$case->localized('meta_title') ?: $case->localized('title')"
    :description="$case->localized('meta_description') ?: $case->excerpt()"
    :keywords="$case->localized('meta_keywords')"
    :image="$case->coverUrl()"
    type="article"
>
    <x-slot:head>
        <script type="application/ld+json">@json($jsonLd)</script>
    </x-slot:head>

    <div class="mx-auto max-w-7xl px-4 py-8">
        <x-breadcrumbs :items="collect([['url' => route('projects.index'), 'label' => __('Projects')]])" :current="$case->localized('title')" />

        <article class="mt-6 grid gap-8 lg:grid-cols-[1fr_320px]">
            <div class="min-w-0">
                <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $case->localized('title') }}</h1>
                @if ($case->localized('summary'))
                    <p class="mt-3 text-base text-slate-600">{{ $case->localized('summary') }}</p>
                @endif

                @if ($gallery !== [])
                    <div class="mt-6 space-y-3" x-data="{ shown: 0 }">
                        <div class="aspect-[16/10] overflow-hidden rounded-2xl bg-slate-100">
                            @foreach ($gallery as $index => $image)
                                <img src="{{ $image['url'] }}" alt="{{ $image['alt'] }}" x-show="shown === {{ $index }}" @if ($index > 0) x-cloak loading="lazy" @endif class="h-full w-full object-cover">
                            @endforeach
                        </div>
                        @if (count($gallery) > 1)
                            <ul class="grid grid-cols-4 gap-3 sm:grid-cols-6">
                                @foreach ($gallery as $index => $image)
                                    <li>
                                        <button type="button" @click="shown = {{ $index }}" :class="shown === {{ $index }} ? 'ring-2 ring-sky-500' : 'ring-1 ring-slate-200'" class="block aspect-square w-full overflow-hidden rounded-xl" aria-label="{{ __('Show image :number', ['number' => $index + 1]) }}">
                                            <img src="{{ $image['url'] }}" alt="" loading="lazy" class="h-full w-full object-cover">
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif

                @if ($content !== '')
                    <div class="mt-8 space-y-4 leading-relaxed text-slate-700 [&_a]:text-sky-600 [&_a]:underline [&_h2]:mt-8 [&_h2]:text-xl [&_h2]:font-bold [&_h2]:text-slate-900 [&_h3]:mt-6 [&_h3]:font-semibold [&_img]:rounded-xl [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6">
                        {!! $content !!}
                    </div>
                @endif
            </div>

            <aside class="space-y-6">
                @if ($facts !== [])
                    <dl class="rounded-2xl border border-slate-200/80 bg-white p-5 text-sm shadow-sm">
                        @foreach ($facts as $label => $value)
                            <div class="flex justify-between gap-4 border-b border-slate-100 py-2 last:border-0">
                                <dt class="font-semibold text-slate-500">{{ $label }}</dt>
                                <dd class="text-right text-slate-900">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
                <div class="rounded-2xl border border-sky-200 bg-sky-50 p-5">
                    <h2 class="font-bold text-slate-900">{{ __('Planning a similar screen?') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('Get an instant quotation for your size, or send us your project details.') }}</p>
                    <a href="{{ route('quote.create') }}" class="mt-4 block rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-4 py-2.5 text-center text-sm font-bold text-white">{{ __('Get a quote') }}</a>
                    @if ($contactUrl = \App\Models\Page::query()->where('template', 'contact')->where('is_published', true)->first())
                        <a href="{{ route('pages.show', $contactUrl) }}" class="mt-2 block text-center text-sm font-semibold text-sky-700 hover:underline">{{ __('Contact us') }}</a>
                    @endif
                </div>
            </aside>
        </article>

        @if ($products->isNotEmpty())
            <section class="mt-14">
                <h2 class="mb-6 text-2xl font-extrabold tracking-tight text-slate-900">{{ __('Products used in this project') }}</h2>
                <x-product-grid :products="$products" />
            </section>
        @endif

        @if ($more->isNotEmpty())
            <section class="mt-14">
                <h2 class="mb-6 text-2xl font-extrabold tracking-tight text-slate-900">{{ __('More projects') }}</h2>
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($more as $item)
                        <x-project-card :case="$item" />
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-layouts.storefront>
