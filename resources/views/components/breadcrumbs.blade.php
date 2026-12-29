{{-- Breadcrumb trail plus schema.org BreadcrumbList. Items: Category models or ['url' => ..., 'label' => ...]. dark: on a dark banner. --}}
@props(['items' => [], 'current', 'dark' => false])

@php
    $trail = collect($items)->map(fn ($item) => is_array($item)
        ? ['url' => $item['url'], 'label' => $item['label']]
        : ['url' => route('categories.show', $item), 'label' => $item->localized('name')])->values();
    $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => collect([['url' => route('home'), 'label' => __('Home')]])
            ->concat($trail)
            ->push(['url' => url()->current(), 'label' => $current])
            ->values()
            ->map(fn (array $crumb, int $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => (string) $crumb['label'], 'item' => $crumb['url']])
            ->all(),
    ];
@endphp

<nav aria-label="Breadcrumb" @class(['text-xs font-medium', 'text-slate-500' => ! $dark, 'text-slate-300' => $dark])>
    <ol class="flex flex-wrap items-center gap-2">
        <li><a href="{{ route('home') }}" class="transition hover:text-sky-600">{{ __('Home') }}</a></li>
        @foreach ($trail as $crumb)
            <li aria-hidden="true" class="text-slate-300">/</li>
            <li><a href="{{ $crumb['url'] }}" class="transition hover:text-sky-600">{{ $crumb['label'] }}</a></li>
        @endforeach
        <li aria-hidden="true" class="text-slate-300">/</li>
        <li aria-current="page" @class(['font-semibold', 'text-slate-900' => ! $dark, 'text-white' => $dark])>{{ $current }}</li>
    </ol>
</nav>
<script type="application/ld+json">@json($jsonLd)</script>
