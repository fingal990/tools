{{--
    可增删、可拖动排序的子表单行（例如运费方式、商品规格）。
    插槽是一行的内容，可以用 Alpine 变量 row、index，以及 field(index, '字段') 生成输入框名字、
    error(index, '字段') 读取校验错误。已有记录要在 rows 里带上 id。

    <x-admin.repeater name="methods" :rows="$rows" :blank="['name' => '', 'is_active' => true]" add-label="添加配送方式">
        <input class="adm-input" :name="field(index, 'name')" x-model="row.name">
    </x-admin.repeater>
--}}
@props(['name', 'rows' => [], 'blank' => [], 'addLabel' => '添加一行', 'min' => 0, 'max' => null, 'title' => null, 'empty' => '还没有内容，点击下方按钮添加。'])
@php
    $errorPrefix = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $repeaterErrors = collect($errors->getMessages())->filter(fn ($messages, $key) => str_starts_with($key, $errorPrefix.'.'))->all();
@endphp
<div x-data="adminRepeater({ name: @js($name), rows: @js(array_values($rows)), blank: @js((object) $blank), errors: @js((object) $repeaterErrors), min: @js($min), max: @js($max) })" {{ $attributes }}>
    <div class="space-y-3" x-ref="list">
        <template x-for="(row, index) in rows" :key="row._key">
            <div data-repeater-row
                 class="rounded-2xl border bg-white transition"
                 :class="over === index && dragging !== index ? 'border-sky-400 ring-2 ring-sky-100' : 'border-slate-200'"
                 @dragover.prevent="dragOver(index)" @drop.prevent="drop(index)">
                <input type="hidden" :name="field(index, 'id')" :value="row.id ?? ''">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-2.5">
                    <div class="flex min-w-0 items-center gap-2">
                        <span class="cursor-grab text-slate-300 hover:text-slate-500 active:cursor-grabbing" draggable="true"
                              @dragstart="dragStart(index, $event)" @dragend="dragging = null; over = null" title="拖动调整顺序">
                            <x-admin.icon name="drag" class="h-4 w-4" stroke="2" />
                        </span>
                        <span class="flex h-5 min-w-5 items-center justify-center rounded-md bg-slate-100 px-1 font-mono text-[10px] font-bold text-slate-500" x-text="index + 1"></span>
                        @if ($title)
                            <span class="truncate text-[13px] font-bold text-slate-700" x-text="{{ $title }}"></span>
                        @endif
                    </div>
                    <div class="flex items-center gap-0.5">
                        <button type="button" class="adm-icon-btn h-7 w-7" @click="move(index, index - 1)" :disabled="index === 0" :class="index === 0 && 'opacity-30'" title="上移" aria-label="上移"><x-admin.icon name="up" class="h-3.5 w-3.5" stroke="2" /></button>
                        <button type="button" class="adm-icon-btn h-7 w-7" @click="move(index, index + 1)" :disabled="index === rows.length - 1" :class="index === rows.length - 1 && 'opacity-30'" title="下移" aria-label="下移"><x-admin.icon name="down" class="h-3.5 w-3.5" stroke="2" /></button>
                        <button type="button" class="adm-icon-btn is-danger h-7 w-7" @click="remove(index)" x-show="rows.length > min" title="删除这一行" aria-label="删除这一行"><x-admin.icon name="trash" class="h-3.5 w-3.5" /></button>
                    </div>
                </div>
                <div class="p-4">
                    {{ $slot }}
                </div>
            </div>
        </template>
        <p x-show="rows.length === 0" class="rounded-2xl border border-dashed border-slate-200 px-4 py-8 text-center text-xs text-slate-400">{{ $empty }}</p>
    </div>
    <button type="button" @click="add()" x-show="max === null || rows.length < max"
            class="mt-3 flex w-full items-center justify-center gap-2 rounded-2xl border border-dashed border-slate-300 px-4 py-3 text-xs font-bold text-slate-500 transition hover:border-sky-300 hover:bg-sky-50/50 hover:text-sky-700">
        <x-admin.icon name="plus" class="h-4 w-4" stroke="2" /> {{ $addLabel }}
    </button>
    @error($errorPrefix)
        <p class="adm-error">{{ $message }}</p>
    @enderror
</div>
