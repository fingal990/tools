@props(['title'])

<x-layouts.storefront :title="$title" :noindex="true">
    <div class="mx-auto max-w-md px-4 py-12">
        <h1 class="text-2xl font-bold">{{ $title }}</h1>
        <x-flash class="mt-4" />
        <div class="mt-6">
            {{ $slot }}
        </div>
    </div>
</x-layouts.storefront>
