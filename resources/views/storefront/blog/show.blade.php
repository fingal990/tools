@php
    $title = $post->localized('title');
    $cover = $post->cover_image ? Storage::disk(\App\Models\MediaFile::DISK)->url($post->cover_image) : null;
    $category = $post->category?->is_active ? $post->category : null;
@endphp
<x-layouts.storefront :title="$post->localized('meta_title') ?: $title" :description="$post->localized('meta_description') ?: $post->summary()" :keywords="$post->localized('meta_keywords')" :image="$cover" type="article">
    <x-slot:head>
        <meta property="article:published_time" content="{{ $post->published_at->toAtomString() }}">
        <meta property="article:modified_time" content="{{ $post->updated_at?->toAtomString() }}">
    </x-slot:head>

    <article class="mx-auto max-w-3xl px-4 py-8">
        <nav aria-label="Breadcrumb" class="text-xs font-medium text-slate-500">
            <ol class="flex flex-wrap items-center gap-2">
                <li><a href="{{ route('home') }}" class="transition hover:text-sky-600">{{ __('Home') }}</a></li>
                <li aria-hidden="true" class="text-slate-300">/</li>
                <li><a href="{{ route('blog.index') }}" class="transition hover:text-sky-600">{{ __('Blog') }}</a></li>
                @if ($category)
                    <li aria-hidden="true" class="text-slate-300">/</li>
                    <li><a href="{{ route('blog.category', $category) }}" class="transition hover:text-sky-600">{{ $category->localized('name') }}</a></li>
                @endif
            </ol>
        </nav>

        <header class="mt-5">
            <h1 class="text-3xl font-extrabold leading-tight tracking-tight text-slate-900 sm:text-4xl">{{ $title }}</h1>
            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500" data-post-meta>
                <time datetime="{{ $post->published_at->toAtomString() }}">{{ $post->published_at->isoFormat('LL') }}</time>
                @if ($category)
                    <a href="{{ route('blog.category', $category) }}" class="font-semibold text-sky-600 hover:text-sky-500">{{ $category->localized('name') }}</a>
                @endif
                <span data-view-count>{{ trans_choice(':count view|:count views', $post->view_count, ['count' => number_format($post->view_count)]) }}</span>
            </div>
        </header>

        @if ($cover)
            <img src="{{ $cover }}" alt="{{ $title }}" class="mt-6 aspect-[16/9] w-full rounded-2xl object-cover shadow-sm ring-1 ring-slate-200/80">
        @endif

        <div class="mt-6 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm sm:p-8">
            <div class="space-y-4 leading-relaxed text-slate-700 [&_a]:text-sky-600 [&_a]:underline [&_blockquote]:border-l-4 [&_blockquote]:border-sky-200 [&_blockquote]:pl-4 [&_blockquote]:text-slate-600 [&_h2]:mt-8 [&_h2]:text-xl [&_h2]:font-bold [&_h2]:text-slate-900 [&_h3]:mt-6 [&_h3]:font-semibold [&_h3]:text-slate-900 [&_img]:rounded-xl [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6">
                {!! $content !!}
            </div>
        </div>

        <div class="mt-8">
            <a href="{{ route('blog.index') }}" class="text-sm font-bold text-sky-600 transition hover:text-sky-500">← {{ __('Back to blog') }}</a>
        </div>
    </article>

    @if ($products->isNotEmpty())
        <section class="mx-auto max-w-7xl px-4 pb-4" aria-labelledby="related-products">
            <h2 id="related-products" class="mb-6 text-2xl font-extrabold tracking-tight text-slate-900">{{ __('Related products') }}</h2>
            <x-product-grid :products="$products" />
        </section>
    @endif
</x-layouts.storefront>
