{{--
    页头：标题、说明和右侧主操作按钮。
    back：列表地址，标题左边显示一个方形返回按钮（只有箭头，提示「返回列表」）；有 back 时整行垂直居中对齐。
--}}
@props(['title', 'description' => null, 'back' => null])
<div {{ $attributes->class(['flex flex-wrap justify-between gap-4', 'items-center' => $back, 'items-end' => ! $back]) }}>
    <div class="flex min-w-0 items-center gap-3">
        @if ($back)
            <a href="{{ $back }}" title="返回列表" aria-label="返回列表"
               class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-800">
                <x-admin.icon name="arrow-left" class="h-4 w-4" />
            </a>
        @endif
        <div class="min-w-0">
            <h1 class="text-xl font-extrabold tracking-tight text-slate-900">{{ $title }}</h1>
            @if ($description)
                <p class="mt-1 text-xs text-slate-500" data-page-description>{{ $description }}</p>
            @endif
        </div>
    </div>
    @if (isset($actions) && trim((string) $actions) !== '')
        <div class="flex flex-wrap items-center gap-2.5">{{ $actions }}</div>
    @endif
</div>
