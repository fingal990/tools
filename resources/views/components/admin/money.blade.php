{{-- 金额输入：表单里是元（美元），数据库里是分。value 传分。 --}}
@props(['name', 'label' => null, 'value' => null, 'hint' => null, 'required' => false, 'wrapperClass' => ''])
@php
    $dollars = $value === null || $value === '' ? null : number_format(((int) $value) / 100, 2, '.', '');
@endphp
<x-admin.input :name="$name" :label="$label" :hint="$hint" :required="$required" :wrapper-class="$wrapperClass"
               type="number" min="0" step="0.01" inputmode="decimal" prefix="$"
               :value="$dollars" {{ $attributes }} />
