{{--
    文本输入框。<x-admin.input name="email" label="邮箱" en="Email" type="email" :value="$admin->email" required />
    en：标签后面浅色的英文名（见 x-admin.field），可不传。
--}}
@props(['name', 'label' => null, 'en' => null, 'type' => 'text', 'value' => null, 'hint' => null, 'required' => false, 'prefix' => null, 'suffix' => null, 'wrapperClass' => '', 'bag' => 'default'])
@php
    $errorKey = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.\Illuminate\Support\Str::slug($errorKey, '-'));
    $invalid = $errors->getBag($bag)->has($errorKey);
    $current = $type === 'password' ? null : old($errorKey, $value);
@endphp
<x-admin.field :name="$name" :label="$label" :en="$en" :hint="$hint" :required="$required" :for="$id" :bag="$bag" :class="$wrapperClass">
    <div class="relative flex items-stretch">
        @if ($prefix)
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-[13px] font-semibold text-slate-400">{{ $prefix }}</span>
        @endif
        <input
            {{ $attributes->except('id')->class(['adm-input', 'is-invalid' => $invalid, 'pl-7' => $prefix, 'pr-12' => $suffix]) }}
            id="{{ $id }}"
            type="{{ $type }}"
            name="{{ $name }}"
            @if ($current !== null) value="{{ $current }}" @endif
            @required($required)
            @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        >
        @if ($suffix)
            <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-[12px] font-semibold text-slate-400">{{ $suffix }}</span>
        @endif
    </div>
</x-admin.field>
