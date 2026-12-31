{{--
    下拉框。options: [值 => 文字]，或分组 [组名 => [值 => 文字]]。
    multiple 时 name 自动加 []，value 传数组。en：标签后面浅色的英文名（见 x-admin.field）。
--}}
@props(['name', 'label' => null, 'en' => null, 'options' => [], 'value' => null, 'placeholder' => null, 'hint' => null, 'required' => false, 'multiple' => false, 'wrapperClass' => ''])
@php
    $errorKey = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.\Illuminate\Support\Str::slug($errorKey, '-'));
    $invalid = $errors->has($errorKey) || $errors->has($errorKey.'.*');
    $current = old($errorKey, $value);
    $selected = collect($multiple ? (array) $current : [$current])
        ->map(fn ($v) => $v instanceof \BackedEnum ? (string) $v->value : (string) $v)
        ->all();
    $isSelected = fn ($optionValue) => in_array((string) $optionValue, $selected, true);
@endphp
<x-admin.field :name="$name" :label="$label" :en="$en" :hint="$hint" :required="$required" :for="$id" :class="$wrapperClass">
    <select {{ $attributes->except('id')->class(['adm-input', 'is-invalid' => $invalid]) }} id="{{ $id }}" name="{{ $multiple ? $name.'[]' : $name }}" @if ($multiple) multiple @endif @required($required)>
        @if ($placeholder !== null && ! $multiple)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            @if (is_array($optionLabel))
                <optgroup label="{{ $optionValue }}">
                    @foreach ($optionLabel as $groupValue => $groupLabel)
                        <option value="{{ $groupValue }}" @selected($isSelected($groupValue))>{{ $groupLabel }}</option>
                    @endforeach
                </optgroup>
            @else
                <option value="{{ $optionValue }}" @selected($isSelected($optionValue))>{{ $optionLabel }}</option>
            @endif
        @endforeach
    </select>
</x-admin.field>
