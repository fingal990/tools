{{--
    列表表格卡片：<x-admin.table :paginator="$rates" empty="还没有税率"> <x-slot:head><th>…</th></x-slot:head> <tr>…</tr> </x-admin.table>
    toolbar 插槽放在表格上方（例如批量操作栏）。compact：列多时缩小单元格左右留白（商品列表）。
--}}
@props(['paginator' => null, 'empty' => '暂无记录', 'emptyHint' => null, 'isEmpty' => null, 'compact' => false])
@php
    $isEmpty = $isEmpty ?? ($paginator !== null && $paginator->isEmpty());
@endphp
<div {{ $attributes->class(['adm-card overflow-hidden']) }}>
    {{ $toolbar ?? '' }}
    <div class="overflow-x-auto">
        <table @class(['adm-table', 'is-compact' => $compact])>
            <thead>
                <tr>{{ $head }}</tr>
            </thead>
            <tbody>
                @if ($isEmpty)
                    <tr>
                        <td colspan="99" class="py-16 text-center">
                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                <x-admin.icon name="list" class="h-6 w-6" />
                            </div>
                            <p class="mt-3 text-sm font-bold text-slate-600">{{ $empty }}</p>
                            @if ($emptyHint)
                                <p class="mt-1 text-xs text-slate-400">{{ $emptyHint }}</p>
                            @endif
                        </td>
                    </tr>
                @else
                    {{ $slot }}
                @endif
            </tbody>
        </table>
    </div>
    @if ($paginator !== null && $paginator->hasPages())
        <div class="border-t border-slate-100 px-5 py-3">
            {{ $paginator->links('admin.partials.pagination') }}
        </div>
    @elseif ($paginator !== null && $paginator->total() > 0)
        <div class="border-t border-slate-100 px-5 py-3 text-xs text-slate-400">共 {{ $paginator->total() }} 条</div>
    @endif
</div>
