@props(['name', 'label', 'type' => 'text', 'value' => null, 'bag' => 'default', 'hint' => null])

@php($errorBag = $errors->getBag($bag))

<div>
    <label for="{{ $attributes->get('id', $name) }}" class="block text-sm font-medium">{{ $label }}</label>
    <input
        {{ $attributes->merge([
            'id' => $name,
            'class' => 'mt-1 w-full rounded-md border px-3 py-2 focus:border-indigo-500 focus:outline-none '.($errorBag->has($name) ? 'border-red-500' : 'border-gray-300'),
        ]) }}
        type="{{ $type }}"
        name="{{ $name }}"
        @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
        @if ($errorBag->has($name)) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
    >
    @if ($hint)
        <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
    @endif
    @if ($errorBag->has($name))
        <p id="{{ $name }}-error" class="mt-1 text-sm text-red-600">{{ $errorBag->first($name) }}</p>
    @endif
</div>
