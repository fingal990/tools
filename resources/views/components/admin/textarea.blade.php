@props(['name', 'label' => null, 'value' => null, 'hint' => null, 'required' => false, 'rows' => 3, 'wrapperClass' => ''])
@php
    $errorKey = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.\Illuminate\Support\Str::slug($errorKey, '-'));
    $invalid = $errors->has($errorKey);
@endphp
<x-admin.field :name="$name" :label="$label" :hint="$hint" :required="$required" :for="$id" :class="$wrapperClass">
    <textarea {{ $attributes->except('id')->class(['adm-input', 'is-invalid' => $invalid]) }} id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required)
              @if ($invalid) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>{{ old($errorKey, $value) }}</textarea>
</x-admin.field>
