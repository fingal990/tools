{{-- 可排序的表头。:current 是控制器传来的 [排序键, 方向]。 --}}
@props(['column', 'label', 'current' => ['', 'asc']])
@php
    [$currentKey, $currentDirection] = $current;
    $active = $currentKey === $column;
    $nextDirection = $active && $currentDirection === 'asc' ? 'desc' : 'asc';
    $url = request()->fullUrlWithQuery(['sort' => $column, 'dir' => $nextDirection, 'page' => null]);
@endphp
<a href="{{ $url }}" {{ $attributes->class(['inline-flex items-center gap-1 transition hover:text-slate-900', 'text-slate-900' => $active]) }}>
    {{ $label }}
    @if ($active)
        <x-admin.icon :name="$currentDirection === 'asc' ? 'up' : 'down'" class="h-3 w-3 text-sky-600" stroke="2.4" />
    @else
        <x-admin.icon name="up-down" class="h-3 w-3 text-slate-300" stroke="2" />
    @endif
</a>
