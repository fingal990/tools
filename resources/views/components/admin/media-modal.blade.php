{{--
    装着媒体库（选择模式）的弹窗。父级 Alpine 组件要有 open 变量。图片选择字段和富文本编辑器都用它。
    弹窗被 teleport 到 body，里面派发的普通 DOM 事件冒泡不到父级组件，所以媒体库和这里用 window 事件通信：
    media-picker-open / media-picker-close（detail 是 id），选好以后 media-picked { field: id, files }。
--}}
@props(['id', 'title' => '从文件管理器选择', 'multiple' => false, 'imagesOnly' => true, 'max' => null])
@php
    $noun = $imagesOnly ? '图片' : '文件';
    $hint = $multiple
        ? "点一下选中，再点一下取消。可以选多个{$noun}".($max ? "（最多 {$max} 个）" : '').'，按点选的顺序加入。'
        : "点一下选中，再点「使用所选」；双击{$noun}可以直接使用。";
@endphp
<template x-teleport="body">
    <div x-show="open" x-cloak class="adm-overlay fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/50 p-3 backdrop-blur-sm sm:p-6"
         @keydown.escape.window="open = false" @media-picker-close.window="if ($event.detail === @js($id)) open = false"
         role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title">
        <div class="flex h-[88vh] w-full max-w-6xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-slate-900/5" @click.outside="open = false">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-600 ring-1 ring-sky-100"><x-admin.icon name="photo" class="h-[18px] w-[18px]" /></span>
                    <div class="min-w-0">
                        <h3 id="{{ $id }}-title" class="truncate text-[15px] font-extrabold text-slate-900">{{ $title }}</h3>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $hint }}</p>
                    </div>
                </div>
                <button type="button" class="adm-icon-btn -mr-1 shrink-0" @click="open = false" title="关闭（Esc）" aria-label="关闭"><x-admin.icon name="x" class="h-4 w-4" /></button>
            </div>
            <x-admin.media-library mode="picker" :field="$id" :multiple="$multiple" :images-only="$imagesOnly" :max="$max" class="min-h-0 flex-1" />
        </div>
    </div>
</template>
