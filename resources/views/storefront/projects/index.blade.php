<x-layouts.storefront
    :title="$application ? $application.' '.__('LED Display Projects') : __('LED Display Projects')"
    :description="__('LED screens we have built for stages, retail, advertising and more, with sizes, pixel pitch and photos.')"
    :keywords="__('LED display projects, LED screen case studies, LED video wall installation')"
>
    <div class="mx-auto max-w-7xl px-4 py-8">
        <x-breadcrumbs :items="collect()" :current="__('Projects')" />

        <div class="mt-4 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ __('Projects') }}</h1>
            <p class="mt-2 max-w-3xl text-sm text-slate-600">{{ __('LED screens we have built for customers around the world.') }}</p>

            @if ($applications->count() > 1)
                <nav aria-label="{{ __('Application') }}" class="mt-5 flex flex-wrap gap-2">
                    <a href="{{ route('projects.index') }}" @class(['rounded-xl border px-4 py-1.5 text-xs font-semibold transition', 'border-sky-500 bg-sky-50 text-sky-700' => ! $application, 'border-slate-200 bg-slate-50 text-slate-700 hover:border-sky-400' => $application])
                       @if (! $application) aria-current="page" @endif>{{ __('All') }}</a>
                    @foreach ($applications as $item)
                        <a href="{{ route('projects.index', ['application' => $item]) }}" @class(['rounded-xl border px-4 py-1.5 text-xs font-semibold transition', 'border-sky-500 bg-sky-50 text-sky-700' => $application === $item, 'border-slate-200 bg-slate-50 text-slate-700 hover:border-sky-400' => $application !== $item])
                           @if ($application === $item) aria-current="page" @endif>{{ $item }}</a>
                    @endforeach
                </nav>
            @endif
        </div>

        @if ($cases->isEmpty())
            <p class="mt-12 text-center text-slate-500">{{ __('Projects are coming soon.') }}</p>
        @else
            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($cases as $case)
                    <x-project-card :case="$case" />
                @endforeach
            </div>

            <div class="mt-10">{{ $cases->links() }}</div>
        @endif
    </div>
</x-layouts.storefront>
