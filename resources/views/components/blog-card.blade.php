{{-- 博客文章卡片（博客列表、首页最新文章）。<x-blog-card :post="$post" /> --}}
@props(['post'])

<article {{ $attributes->class('group flex flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-md') }}>
    <a href="{{ route('blog.show', $post) }}" class="relative block aspect-[16/9] overflow-hidden bg-gradient-to-br from-slate-900 via-slate-800 to-sky-900" tabindex="-1" aria-hidden="true">
        @if ($post->cover_image)
            <img src="{{ Storage::disk(\App\Models\MediaFile::DISK)->url($post->cover_image) }}" alt="" loading="lazy"
                 class="h-full w-full object-cover transition duration-300 group-hover:scale-105">
        @else
            <span class="tech-grid-bg absolute inset-0 opacity-60"></span>
            <span class="absolute inset-0 flex items-center justify-center text-3xl font-black tracking-tight text-white/20">{{ config('app.name') }}</span>
        @endif
    </a>

    <div class="flex flex-1 flex-col p-5">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs font-medium text-slate-500">
            @if ($post->category?->is_active)
                <a href="{{ route('blog.category', $post->category) }}" class="font-bold text-sky-600 transition hover:text-sky-500">{{ $post->category->localized('name') }}</a>
            @endif
            <time datetime="{{ $post->published_at->toAtomString() }}">{{ $post->published_at->isoFormat('LL') }}</time>
            <span>{{ trans_choice(':count view|:count views', $post->view_count, ['count' => number_format($post->view_count)]) }}</span>
        </div>

        <h3 class="mt-2 line-clamp-2 text-base font-bold leading-snug text-slate-900 transition group-hover:text-sky-600">
            <a href="{{ route('blog.show', $post) }}">{{ $post->localized('title') }}</a>
        </h3>

        @if ($summary = $post->summary(140))
            <p class="mt-2 line-clamp-3 text-sm leading-relaxed text-slate-600">{{ $summary }}</p>
        @endif

        <a href="{{ route('blog.show', $post) }}" class="mt-auto pt-4 text-xs font-bold text-sky-600 transition hover:text-sky-500" aria-label="{{ __('Read more') }}: {{ $post->localized('title') }}">
            {{ __('Read more') }} →
        </a>
    </div>
</article>
