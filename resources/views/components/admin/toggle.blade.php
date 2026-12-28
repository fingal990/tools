{{-- 列表里直接保存的开关：PATCH {field, value} 到 url（控制器用 TogglesFields）。disabled 时只显示状态（没有编辑权限）。 --}}
@props(['url', 'field', 'checked' => false, 'label', 'disabled' => false])
@if ($disabled)
    <span role="switch" aria-checked="{{ $checked ? 'true' : 'false' }}" aria-disabled="true" aria-label="{{ $label }}" title="{{ $label }}（没有编辑权限）"
          @class(['relative inline-flex h-5 w-9 shrink-0 cursor-not-allowed rounded-full opacity-50', 'bg-emerald-500' => $checked, 'bg-slate-300' => ! $checked])>
        <span @class(['absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow', 'translate-x-4' => $checked])></span>
    </span>
@else
    <button type="button" role="switch" x-data="adminToggle({ url: @js($url), field: @js($field), on: @js((bool) $checked) })"
            @click="flip()" :aria-checked="on.toString()" aria-checked="{{ $checked ? 'true' : 'false' }}" aria-label="{{ $label }}" title="{{ $label }}"
            class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition focus-visible:ring-2 focus-visible:ring-sky-400 focus-visible:outline-none"
            :class="[on ? 'bg-emerald-500' : 'bg-slate-300', busy && 'opacity-60']">
        <span class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow transition" :class="on && 'translate-x-4'"></span>
    </button>
@endif
