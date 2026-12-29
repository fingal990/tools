{{-- 博客列表（全部文章 / 分类页共用）。$current 是当前分类，全部文章时为 null。 --}}
@php
    $heading = $current?->localized('name') ?? __('Blog');
    $intro = $current?->localized('description') ?: __('Guides, tips and news from :name.', ['name' => config('app.name')]);
@endphp
<x-layouts.storefront :title="$heading" :description="$intro">
    <div class="mx-auto max-w-7xl px-4 py-8">
        <nav aria-label="Breadcrumb" class="text-xs font-medium text-slate-500">
            <ol class="flex flex-wrap items-center gap-2">
                <li><a href="{{ route('home') }}" class="transition hover:text-sky-600">{{ __('Home') }}</a></li>
                <li aria-hidden="true" class="text-slate-300">/</li>
                @if ($current)
                    <li><a href="{{ route('blog.index') }}" class="transition hover:text-sky-600">{{ __('Blog') }}</a></li>
                    <li aria-hidden="true" class="text-slate-300">/</li>
                @endif
                <li aria-current="page" class="font-semibold text-slate-900">{{ $heading }}</li>
            </ol>
        </nav>

        <div class="mt-4 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $heading }}</h1>
            <p class="mt-2 max-w-3xl text-sm text-slate-600">{{ $intro }}</p>

            @if ($categories->isNotEmpty())
                <ul class="mt-5 flex flex-wrap gap-2" aria-label="{{ __('Blog categories') }}">
                    <li>
                        <a href="{{ route('blog.index') }}" @if (! $current) aria-current="page" @endif
                           @class([
                               'inline-block rounded-xl border px-4 py-1.5 text-xs font-semibold transition',
                               'border-sky-500 bg-sky-500 text-white' => ! $current,
                               'border-slate-200 bg-slate-50 text-slate-700 hover:border-sky-400 hover:bg-sky-50 hover:text-sky-600' => $current,
                           ])>{{ __('All posts') }}</a>
                    </li>
                    @foreach ($categories as $category)
                        @php($on = $current?->is($category))
                        <li>
                            <a href="{{ route('blog.category', $category) }}" @if ($on) aria-current="page" @endif
                               @class([
                                   'inline-block rounded-xl border px-4 py-1.5 text-xs font-semibold transition',
                                   'border-sky-500 bg-sky-500 text-white' => $on,
                                   'border-slate-200 bg-slate-50 text-slate-700 hover:border-sky-400 hover:bg-sky-50 hover:text-sky-600' => ! $on,
                               ])>{{ $category->localized('name') }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        @if ($posts->isEmpty())
            <p class="mt-12 text-center text-slate-500">{{ __('No posts yet. Check back soon.') }}</p>
        @else
            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($posts as $post)
                    <x-blog-card :post="$post" />
                @endforeach
            </div>

            <div class="mt-10">{{ $posts->links() }}</div>
        @endif
    </div>
</x-layouts.storefront>
