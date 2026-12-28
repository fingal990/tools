@props(['items' => [], 'current'])

<nav aria-label="Breadcrumb" class="text-xs font-medium text-slate-500">
    <ol class="flex flex-wrap items-center gap-2">
        <li><a href="{{ route('home') }}" class="transition hover:text-sky-600">{{ __('Home') }}</a></li>
        @foreach ($items as $item)
            <li aria-hidden="true" class="text-slate-300">/</li>
            <li><a href="{{ route('categories.show', $item) }}" class="transition hover:text-sky-600">{{ $item->localized('name') }}</a></li>
        @endforeach
        <li aria-hidden="true" class="text-slate-300">/</li>
        <li aria-current="page" class="font-semibold text-slate-900">{{ $current }}</li>
    </ol>
</nav>
