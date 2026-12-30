{{--
    列表表格卡片：<x-admin.table :paginator="$rates" empty="还没有税率"> <x-slot:head><th>…</th></x-slot:head> <tr>…</tr> </x-admin.table>
    toolbar 插槽放在表格上方（例如批量操作栏）。compact：列多时缩小单元格左右留白（商品列表）。
    emptyAction 插槽：列表为空时显示在说明下面的按钮（例如「添加第一个税率」）。
    网址带了筛选条件（page、sort、dir 以外有值的参数）时，空列表改成「没有符合条件的记录」和「清除筛选」，不显示 emptyAction。
--}}
@props(['paginator' => null, 'empty' => '暂无记录', 'emptyHint' => null, 'isEmpty' => null, 'compact' => false])
@php
    $isEmpty = $isEmpty ?? ($paginator !== null && $paginator->isEmpty());
    $filtered = collect(request()->query())->except(['page', 'sort', 'dir'])->filter(fn ($value) => filled($value))->isNotEmpty();
@endphp
<div {{ $attributes->class(['adm-card overflow-hidden']) }}>
    {{ $toolbar ?? '' }}
    <div class="overflow-x-auto">
        <table @class(['adm-table', 'is-compact' => $compact])>
            <thead>
                <tr>{{ $head }}</tr>
            </thead>
            <tbody>
                @unless ($isEmpty)
                    {{ $slot }}
                @endunless
            </tbody>
        </table>
    </div>
    @if ($isEmpty)
        {{-- 放在横向滚动区外面：手机上列多时也在卡片中间显示 --}}
        <div class="px-5 py-16 text-center">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                <x-admin.icon name="list" class="h-6 w-6" />
            </div>
            @if ($filtered)
                <p class="mt-3 text-sm font-bold text-slate-600">没有符合条件的记录</p>
                <p class="mt-1 text-xs text-slate-400">换个关键词或条件，或者清除筛选查看全部。</p>
                <a href="{{ url()->current() }}" class="adm-btn adm-btn-secondary adm-btn-sm mt-4">清除筛选</a>
            @else
                <p class="mt-3 text-sm font-bold text-slate-600">{{ $empty }}</p>
                @if ($emptyHint)
                    <p class="mt-1 text-xs text-slate-400">{{ $emptyHint }}</p>
                @endif
                @if (isset($emptyAction) && $emptyAction->hasActualContent())
                    <div class="mt-4 flex flex-wrap justify-center gap-2">{{ $emptyAction }}</div>
                @endif
            @endif
        </div>
    @endif
    @if ($paginator !== null && $paginator->hasPages())
        <div class="border-t border-slate-100 px-5 py-3">
            {{ $paginator->links('admin.partials.pagination') }}
        </div>
    @elseif ($paginator !== null && $paginator->total() > 0)
        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-400">共 {{ $paginator->total() }} 条</div>
    @endif
</div>
