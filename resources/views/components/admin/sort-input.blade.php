{{--
    排序数字框，右边「−10」「+10」按钮（components/sort-input.js）：不会小于 min，传了 max 时不会超过 max。
    在禁用的 fieldset 里（只读页）输入框和按钮一起禁用。
    <x-admin.sort-input name="sort_order" label="排序" en="Sort Order" :value="$category->sort_order" :max="65535" hint="数字小的排在前面。" />
    name / label / en / hint / required   同 x-admin.input
    value   当前值（有 old() 时用 old()）
    min     最小值，默认 0；max 最大值，默认不限
    step    按钮一次加减多少，默认 10
    其他属性（placeholder 等）加在输入框上。
--}}
@props(['name', 'label' => null, 'en' => null, 'value' => null, 'min' => 0, 'max' => null, 'step' => 10, 'hint' => null, 'required' => false])
@php
    $errorKey = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = 'f-'.\Illuminate\Support\Str::slug($errorKey, '-');
    $invalid = $errors->has($errorKey);
    $current = old($errorKey, $value);
    $buttonClass = 'h-9 w-8 shrink-0 rounded-lg border border-slate-200 bg-slate-50 text-xs font-bold text-slate-700 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-50';
@endphp
<x-admin.field :name="$name" :label="$label" :en="$en" :hint="$hint" :required="$required" :for="$id">
    <div class="flex items-center gap-2" x-data="adminSortInput({ min: @js((int) $min), max: @js($max === null ? null : (int) $max) })">
        <input {{ $attributes->class(['adm-input font-mono font-bold', 'is-invalid' => $invalid]) }} type="number" id="{{ $id }}" name="{{ $name }}" x-ref="number"
               min="{{ (int) $min }}" @if ($max !== null) max="{{ (int) $max }}" @endif @if ($current !== null && $current !== '') value="{{ $current }}" @endif @required($required)
               @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
        <button type="button" class="{{ $buttonClass }}" @click="bump(-{{ (int) $step }})" aria-label="减 {{ (int) $step }}">−{{ (int) $step }}</button>
        <button type="button" class="{{ $buttonClass }}" @click="bump({{ (int) $step }})" aria-label="加 {{ (int) $step }}">+{{ (int) $step }}</button>
    </div>
</x-admin.field>
