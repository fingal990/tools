{{-- 和上一期相比的涨跌。<x-admin.stat-change :change="12.5" :previous="40" />；上一期为 0 时 change 是 null。 --}}
@props(['change' => null, 'previous' => null])
@if ($change === null)
    <span {{ $attributes->class(['text-[11px] font-medium text-slate-400']) }}>上一期{{ $previous === 0 ? '为 0' : '无数据' }}</span>
@elseif ($change == 0)
    <span {{ $attributes->class(['text-[11px] font-bold text-slate-500']) }}>和上一期持平</span>
@else
    <span {{ $attributes->class(['text-[11px] font-bold', 'text-emerald-600' => $change > 0, 'text-rose-600' => $change < 0]) }}
          title="上一期 {{ number_format((int) $previous) }}">
        {{ $change > 0 ? '▲' : '▼' }} {{ rtrim(rtrim(number_format(abs($change), 1), '0'), '.') }}%
    </span>
@endif
