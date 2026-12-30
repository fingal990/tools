{{--
    访问统计的排行列表：名称 + 数值 + 比例条。
    <x-admin.stat-bars :rows="$rows" value="count" label="label" unit=" 次" empty="暂无数据" />
    每行可选：url（链接）、deleted（已删除的内容显示为灰色）、hint（数值后面的小字）。
--}}
@props(['rows' => [], 'value' => 'count', 'label' => 'label', 'unit' => '', 'empty' => '这段时间没有数据。'])
@php
    $max = max(1, (int) collect($rows)->max($value));
@endphp
<ul {{ $attributes->class(['space-y-3']) }}>
    @forelse ($rows as $row)
        @php
            $text = (string) ($row[$label] ?? $row['key']);
        @endphp
        <li>
            <div class="mb-1 flex items-center justify-between gap-3 text-xs">
                @if (! empty($row['url']))
                    <a href="{{ $row['url'] }}" class="min-w-0 truncate font-semibold text-slate-700 hover:text-sky-700" title="{{ $text }}">{{ $text }}</a>
                @else
                    <span @class(['min-w-0 truncate font-semibold', 'text-slate-400' => ! empty($row['deleted']), 'text-slate-700' => empty($row['deleted'])]) title="{{ $text }}">{{ $text === '' ? '（空）' : $text }}</span>
                @endif
                <span class="shrink-0 font-mono font-bold text-slate-600">
                    {{ number_format($row[$value]) }}{{ $unit }}
                    @isset($row['hint'])<span class="font-sans font-medium text-slate-400"> {{ $row['hint'] }}</span>@endisset
                </span>
            </div>
            <div class="h-1.5 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-gradient-to-r from-sky-400 to-sky-600" style="width: {{ max(2, (int) round($row[$value] / $max * 100)) }}%"></div>
            </div>
        </li>
    @empty
        <li class="py-6 text-center text-xs text-slate-400">{{ $empty }}</li>
    @endforelse
</ul>
