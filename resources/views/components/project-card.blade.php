@props(['case'])

<a href="{{ route('projects.show', $case) }}" class="group flex flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm transition hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-lg hover:shadow-sky-500/10">
    <div class="aspect-[16/10] overflow-hidden bg-slate-100">
        @if ($case->coverUrl())
            <img src="{{ $case->coverUrl() }}" alt="{{ $case->imageAlt(0) }}" loading="lazy" class="h-full w-full object-cover transition duration-300 group-hover:scale-105">
        @endif
    </div>
    <div class="flex flex-1 flex-col p-5">
        <p class="text-[11px] font-bold uppercase tracking-wider text-sky-600">
            {{ collect([$case->application, $case->year])->filter()->implode(' · ') }}
        </p>
        <h3 class="mt-1.5 line-clamp-2 font-bold text-slate-900 group-hover:text-sky-600">{{ $case->localized('title') }}</h3>
        @if ($case->location || $case->country)
            <p class="mt-1 text-xs text-slate-500">{{ collect([$case->location, $case->country ? config('countries.'.$case->country) : null])->filter()->implode(', ') }}</p>
        @endif
        <p class="mt-3 line-clamp-3 text-sm text-slate-600">{{ $case->excerpt(140) }}</p>
        @if ($case->screen_spec)
            <p class="mt-auto pt-4 text-xs font-semibold text-slate-700">{{ $case->screen_spec }}</p>
        @endif
    </div>
</a>
