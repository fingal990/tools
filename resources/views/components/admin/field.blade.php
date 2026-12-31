{{--
    表单字段外壳：标签 + 控件（插槽）+ 提示 + 错误。
    name 用表单里的名字（如 methods[0][name]），自动换成错误键 methods.0.name。
    en：标签后面浅色的英文名，显示成「网址名称 (URL Slug)」；错误提示不变。
--}}
@props(['name' => null, 'label' => null, 'en' => null, 'hint' => null, 'required' => false, 'for' => null, 'bag' => 'default'])
@php
    $errorKey = $name ? trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.') : null;
    $errorBag = $errors->getBag($bag);
    $error = $errorKey ? $errorBag->first($errorKey) : null;
    $fieldId = $for ?? ($name ? 'f-'.\Illuminate\Support\Str::slug($errorKey, '-') : null);
@endphp
<div {{ $attributes }}>
    @if ($label)
        <label @if ($fieldId) for="{{ $fieldId }}" @endif class="adm-label">
            {{ $label }}
            @if ($en)
                <span class="font-medium text-slate-400">({{ $en }})</span>
            @endif
            @if ($required)
                <span class="text-rose-500">*</span>
            @endif
        </label>
    @endif
    {{ $slot }}
    @if ($hint)
        <p class="adm-hint">{{ $hint }}</p>
    @endif
    @if ($error)
        <p class="adm-error" @if ($fieldId) id="{{ $fieldId }}-error" @endif>{{ $error }}</p>
    @endif
</div>
