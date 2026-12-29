<x-layouts.storefront :title="$page->localized('meta_title') ?: $page->localized('title')" :description="$page->localized('meta_description')" :keywords="$page->localized('meta_keywords')">
    <article @class(['mx-auto px-4 py-10', 'max-w-3xl' => ! $page->isContact(), 'max-w-5xl' => $page->isContact()])>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-8 shadow-sm">
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $page->localized('title') }}</h1>
            <div class="mt-6 space-y-4 text-slate-700 [&_a]:text-sky-600 [&_a]:underline [&_h2]:mt-8 [&_h2]:text-xl [&_h2]:font-bold [&_h2]:text-slate-900 [&_h3]:mt-6 [&_h3]:font-semibold [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6">
                {!! $content !!}
            </div>
        </div>

        @if ($page->isContact())
            @include('storefront.partials.contact-form')
        @endif
    </article>
</x-layouts.storefront>
