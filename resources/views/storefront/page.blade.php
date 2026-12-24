<x-layouts.storefront :title="$page->title" :description="$page->meta_description">
    <article class="mx-auto max-w-3xl px-4 py-10">
        <h1 class="text-3xl font-bold">{{ $page->title }}</h1>
        <div class="mt-6 space-y-4 text-gray-700 [&_a]:text-indigo-600 [&_a]:underline [&_h2]:mt-8 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:text-gray-900 [&_h3]:mt-6 [&_h3]:font-semibold [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6">
            {!! $content !!}
        </div>
    </article>
</x-layouts.storefront>
