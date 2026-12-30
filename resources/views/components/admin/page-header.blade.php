{{-- 页头：标题、说明和右侧主操作按钮。 --}}
@props(['title', 'description' => null, 'back' => null])
<div {{ $attributes->class(['flex flex-wrap items-end justify-between gap-4']) }}>
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" class="mb-2 inline-flex items-center gap-1 text-xs font-bold text-slate-400 transition hover:text-slate-700">
                <x-admin.icon name="arrow-left" class="h-3.5 w-3.5" stroke="2" /> 返回
            </a>
        @endif
        <h1 class="text-xl font-extrabold tracking-tight text-slate-900">{{ $title }}</h1>
        @if ($description)
            <p class="mt-1 text-xs text-slate-500" data-page-description>{{ $description }}</p>
        @endif
    </div>
    @if (isset($actions) && trim((string) $actions) !== '')
        <div class="flex flex-wrap items-center gap-2.5">{{ $actions }}</div>
    @endif
</div>
