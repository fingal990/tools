{{-- 访问统计的页面路径排行。<x-admin.stat-paths :rows="$rows" count-label="浏览量" /> --}}
@props(['rows' => [], 'countLabel' => '浏览量'])
<div {{ $attributes->class(['max-h-[28rem] overflow-y-auto']) }}>
    <table class="adm-table">
        <thead><tr><th>页面</th><th class="text-right">{{ $countLabel }}</th><th class="text-right">访客</th></tr></thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="max-w-[360px]">
                        @if (str_contains($row['key'], '{'))
                            <span class="block truncate font-mono text-xs text-slate-600" title="私密链接不记录具体地址">{{ $row['key'] }}</span>
                        @else
                            <a href="{{ url($row['key']) }}" target="_blank" rel="noopener" class="block truncate font-mono text-xs text-sky-700 hover:underline" title="{{ $row['key'] }}">{{ $row['key'] }}</a>
                        @endif
                    </td>
                    <td class="text-right font-mono">{{ number_format($row['count']) }}</td>
                    <td class="text-right font-mono">{{ number_format($row['visitors']) }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="py-8 text-center text-xs text-slate-400">这段时间没有数据。</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
