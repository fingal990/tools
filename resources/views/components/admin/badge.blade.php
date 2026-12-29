{{-- 状态标签。color 用枚举的颜色名：success / danger / warning / info / primary / gray。 --}}
@props(['color' => 'gray'])
@php
    $tones = [
        'success' => 'bg-emerald-50 text-emerald-700 ring-emerald-100',
        'danger' => 'bg-rose-50 text-rose-700 ring-rose-100',
        'warning' => 'bg-amber-50 text-amber-700 ring-amber-100',
        'info' => 'bg-indigo-50 text-indigo-700 ring-indigo-100',
        'primary' => 'bg-sky-50 text-sky-700 ring-sky-100',
        'gray' => 'bg-slate-100 text-slate-600 ring-slate-200',
    ];
@endphp
<span {{ $attributes->class(['inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold whitespace-nowrap ring-1', $tones[$color] ?? $tones['gray']]) }}>{{ $slot }}</span>
