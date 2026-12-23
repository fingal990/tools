@props(['items' => [], 'current'])

<nav aria-label="Breadcrumb" class="text-sm text-gray-500">
    <ol class="flex flex-wrap items-center gap-2">
        <li><a href="{{ route('home') }}" class="hover:text-indigo-600">Home</a></li>
        @foreach ($items as $item)
            <li aria-hidden="true">/</li>
            <li><a href="{{ route('categories.show', $item) }}" class="hover:text-indigo-600">{{ $item->name }}</a></li>
        @endforeach
        <li aria-hidden="true">/</li>
        <li aria-current="page" class="text-gray-900">{{ $current }}</li>
    </ol>
</nav>
