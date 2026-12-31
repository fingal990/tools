{{--
    可搜索的下拉框。<x-admin.combobox name="country_code" label="国家/地区" :options="config('countries')" :value="$rate->country_code" required />
    multiple 时提交 name[]，value 传数组。没有选中值时提交空字符串（multiple 时什么都不提交，后端按空数组处理）。
    en：标签后面浅色的英文名（见 x-admin.field）。
--}}
@props(['name', 'label' => null, 'en' => null, 'options' => [], 'value' => null, 'placeholder' => '请选择', 'hint' => null, 'required' => false, 'multiple' => false, 'max' => null, 'wrapperClass' => ''])
@php
    $errorKey = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = 'f-'.\Illuminate\Support\Str::slug($errorKey, '-');
    $current = old($errorKey, $value);
    $current = collect($multiple ? (array) $current : [$current])
        ->map(fn ($v) => $v instanceof \BackedEnum ? $v->value : $v)
        ->filter(fn ($v) => $v !== null && $v !== '')
        ->map(fn ($v) => (string) $v)
        ->values()
        ->all();
    $optionList = collect($options)->map(fn ($label, $key) => ['value' => (string) $key, 'label' => (string) $label])->values()->all();
    $invalid = $errors->has($errorKey) || $errors->has($errorKey.'.*');
@endphp
<x-admin.field :name="$name" :label="$label" :en="$en" :hint="$hint" :required="$required" :for="$id" :class="$wrapperClass">
    <div class="relative" x-data="adminCombobox({ options: @js($optionList), selected: @js($current), multiple: @js((bool) $multiple), max: @js($max) })"
         @click.outside="close()" @keydown.escape.stop="close()" {{ $attributes }}>
        @if ($multiple)
            <template x-for="value in selected" :key="value">
                <input type="hidden" name="{{ $name }}[]" :value="value">
            </template>
        @else
            <input type="hidden" name="{{ $name }}" :value="selected[0] ?? ''">
        @endif

        <button type="button" id="{{ $id }}" @click="open ? close() : openList()" @keydown.down.prevent="openList()"
                @class(['adm-input flex min-h-[38px] items-center justify-between gap-2 text-left', 'is-invalid' => $invalid])
                :aria-expanded="open" aria-haspopup="listbox">
            @if ($multiple)
                <span class="flex min-w-0 flex-wrap gap-1">
                    <template x-for="option in selectedOptions" :key="option.value">
                        <span class="inline-flex items-center gap-1 rounded-md bg-sky-50 px-1.5 py-0.5 text-[11px] font-bold text-sky-700 ring-1 ring-sky-100">
                            <span x-text="option.label"></span>
                            <span role="button" tabindex="-1" class="text-sky-400 hover:text-rose-500" @click.stop="remove(option.value)" aria-label="移除">×</span>
                        </span>
                    </template>
                    <span x-show="selected.length === 0" class="text-slate-300">{{ $placeholder }}</span>
                </span>
            @else
                <span class="truncate" :class="selected.length ? 'text-slate-900' : 'text-slate-300'" x-text="selected.length ? summary : @js($placeholder)">{{ $placeholder }}</span>
            @endif
            <x-admin.icon name="up-down" class="h-4 w-4 text-slate-400" />
        </button>

        <div x-show="open" x-cloak x-transition.origin.top class="absolute z-40 mt-1.5 w-full min-w-[220px] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
            <div class="border-b border-slate-100 p-2">
                <input type="text" x-ref="search" x-model="query" @input="highlighted = 0" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="choose()"
                       placeholder="输入关键字搜索…" class="adm-input py-1.5 text-xs" aria-label="搜索选项">
            </div>
            <ul class="max-h-64 overflow-y-auto p-1" role="listbox" x-ref="list" @if ($multiple) aria-multiselectable="true" @endif>
                <template x-for="(option, index) in filtered" :key="option.value">
                    <li role="option" :aria-selected="isSelected(option.value)" :data-index="index"
                        @click="toggle(option)" @mouseenter="highlighted = index"
                        class="flex cursor-pointer items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-[13px]"
                        :class="index === highlighted ? 'bg-sky-50 text-sky-800' : 'text-slate-700'">
                        <span class="truncate" x-text="option.label"></span>
                        <span x-show="isSelected(option.value)" class="text-sky-600"><x-admin.icon name="check" class="h-3.5 w-3.5" stroke="2.4" /></span>
                    </li>
                </template>
                <li x-show="filtered.length === 0" class="px-3 py-6 text-center text-xs text-slate-400">没有匹配的选项</li>
            </ul>
            @if (! $required || $multiple)
                <div class="flex justify-between border-t border-slate-100 px-3 py-2 text-[11px]" x-show="selected.length">
                    <button type="button" class="font-semibold text-slate-400 hover:text-rose-500" @click="clear()">清空</button>
                    @if ($multiple)
                        <span class="text-slate-400">已选 <span x-text="selected.length"></span> 项</span>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-admin.field>
