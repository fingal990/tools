{{--
    装着媒体库（选择模式）的弹窗。父级 Alpine 组件要有 open 变量；选中文件后派发 window 事件
    media-picked { field: id, files }。图片选择字段和富文本编辑器都用它。
--}}
@props(['id', 'title' => '从文件管理器选择', 'multiple' => false, 'imagesOnly' => true, 'max' => null])
<template x-teleport="body">
    <div x-show="open" x-cloak class="adm-overlay fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-sm" @keydown.escape.window="open = false" role="dialog" aria-modal="true">
        <div class="flex h-[85vh] w-full max-w-6xl flex-col rounded-2xl border border-slate-200 bg-slate-100 shadow-2xl" @click.outside="open = false">
            <div class="flex items-center justify-between border-b border-slate-200 bg-white px-5 py-3.5">
                <h3 class="text-[15px] font-extrabold text-slate-900">{{ $title }}</h3>
                <button type="button" class="adm-icon-btn" @click="open = false" aria-label="关闭"><x-admin.icon name="x" class="h-4 w-4" /></button>
            </div>
            <x-admin.media-library mode="picker" :field="$id" :multiple="$multiple" :images-only="$imagesOnly" :max="$max" class="min-h-0 flex-1 p-4" />
        </div>
    </div>
</template>
