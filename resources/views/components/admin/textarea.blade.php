{{-- 多行文本框。<x-admin.textarea name="description" label="分类描述" en="Description" :value="$category->description" rows="4" />；en 见 x-admin.field。 --}}
@props(['name', 'label' => null, 'en' => null, 'value' => null, 'hint' => null, 'required' => false, 'rows' => 3, 'wrapperClass' => ''])
@php
    $errorKey = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.\Illuminate\Support\Str::slug($errorKey, '-'));
    $invalid = $errors->has($errorKey);
@endphp
<x-admin.field :name="$name" :label="$label" :en="$en" :hint="$hint" :required="$required" :for="$id" :class="$wrapperClass">
    <textarea {{ $attributes->except('id')->class(['adm-input', 'is-invalid' => $invalid]) }} id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required)
              @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>{{ old($errorKey, $value) }}</textarea>
</x-admin.field>
