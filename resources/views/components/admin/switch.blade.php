{{--
    表单里的开关（提交 1 / 0）。<x-admin.switch name="is_active" label="上架" en="Active" :checked="$product->is_active" />
    en：标签后面浅色的英文名（同 x-admin.field）。列表里直接保存的开关用 x-admin.toggle。
--}}
@props(['name', 'label', 'en' => null, 'checked' => false, 'hint' => null, 'disabled' => false])
@php
    $errorKey = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $on = (bool) old($errorKey, $checked);
@endphp
<div {{ $attributes->only('class') }} x-data="{ on: @js($on) }">
    {{-- 禁用时变灰：disabled 参数和外面禁用的 fieldset（只读页面）都会让输入框 :disabled --}}
    <label class="flex cursor-pointer items-start justify-between gap-4 select-none has-[input:disabled]:cursor-not-allowed has-[input:disabled]:opacity-50">
        <span class="min-w-0">
            <span class="block text-[13px] font-bold text-slate-700">{{ $label }}@if ($en) <span class="font-medium text-slate-400">({{ $en }})</span>@endif</span>
            @if ($hint)
                <span class="mt-0.5 block text-[11px] text-slate-400">{{ $hint }}</span>
            @endif
        </span>
        <input type="hidden" name="{{ $name }}" value="0" @disabled($disabled)>
        <input type="checkbox" name="{{ $name }}" value="1" class="peer sr-only" x-model="on" @checked($on) @disabled($disabled) {{ $attributes->except('class') }}>
        <span class="relative mt-0.5 inline-flex h-5 w-9 shrink-0 rounded-full transition peer-focus-visible:ring-2 peer-focus-visible:ring-sky-400 peer-disabled:bg-slate-300 peer-disabled:peer-checked:bg-slate-400"
              :class="on ? 'bg-sky-600' : 'bg-slate-300'" aria-hidden="true">
            <span class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow transition" :class="on ? 'translate-x-4' : ''"></span>
        </span>
    </label>
    @error($errorKey)
        <p class="adm-error">{{ $message }}</p>
    @enderror
</div>
