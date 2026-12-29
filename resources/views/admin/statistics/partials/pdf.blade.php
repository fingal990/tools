{{-- 访问统计 → PDF 下载 --}}
<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
    <div class="adm-card p-5">
        <span class="mb-1.5 block text-[11px] font-bold tracking-wider text-slate-400 uppercase">下载次数</span>
        <span class="block text-3xl font-extrabold tracking-tight text-slate-900 tabular-nums">{{ number_format($data['total']['count']) }}</span>
        <x-admin.stat-change :change="$data['change']" :previous="$data['previous']" class="mt-1.5 block" />
    </div>
    <div class="adm-card p-5">
        <span class="mb-1.5 block text-[11px] font-bold tracking-wider text-slate-400 uppercase">下载人数</span>
        <span class="block text-3xl font-extrabold tracking-tight text-slate-900 tabular-nums">{{ number_format($data['total']['visitors']) }}</span>
        <span class="mt-1.5 block text-[11px] text-slate-400">每天去重后相加</span>
    </div>
    <div class="adm-card p-5">
        <span class="mb-1.5 block text-[11px] font-bold tracking-wider text-slate-400 uppercase">平均每人</span>
        <span class="block text-3xl font-extrabold tracking-tight text-slate-900 tabular-nums">{{ $data['total']['visitors'] > 0 ? number_format($data['total']['count'] / $data['total']['visitors'], 1) : '—' }}</span>
        <span class="mt-1.5 block text-[11px] text-slate-400">次下载（只算前台报价页的「Download PDF」，后台下载不计）</span>
    </div>
</div>

<div class="adm-card p-6">
    <h3 class="mb-4 text-sm font-extrabold text-slate-900">下载趋势</h3>
    <div class="h-64">
        <canvas x-data="adminChart({ type: 'line', labels: @js($data['chart']['labels']), datasets: @js($data['chart']['datasets']) })" role="img" aria-label="PDF 下载趋势图"></canvas>
    </div>
</div>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
    <div class="adm-card p-6">
        <h3 class="mb-4 text-sm font-extrabold text-slate-900">按箱体</h3>
        <x-admin.stat-bars :rows="$data['products']" unit=" 次" empty="这段时间没有下载。" />
    </div>
    <div class="adm-card p-6">
        <h3 class="mb-4 text-sm font-extrabold text-slate-900">按访客的国家/地区</h3>
        <x-admin.stat-bars :rows="$data['countries']" unit=" 次" empty="这段时间没有下载。" />
    </div>
</div>

<div class="adm-card overflow-hidden">
    <div class="border-b border-slate-100 px-6 py-4">
        <h3 class="text-sm font-extrabold text-slate-900">最近 50 次下载</h3>
        @unless ($data['keepsDetails'])
            <p class="mt-0.5 text-[11px] text-amber-600">明细只保留 {{ \App\Support\Stats\Stats::KEEP_DAYS }} 天，更早的下载只计入上面的汇总。</p>
        @endunless
    </div>
    <div class="overflow-x-auto">
        <table class="adm-table">
            <thead><tr><th>时间</th><th>报价单</th><th class="text-right">金额</th><th>箱体</th><th>国家/地区</th><th>设备</th></tr></thead>
            <tbody>
                @forelse ($data['recent'] as $row)
                    <tr>
                        <td class="whitespace-nowrap text-slate-500">{{ $row['at']->format('m-d H:i') }}</td>
                        <td>
                            @if ($row['quote_url'])
                                <a href="{{ $row['quote_url'] }}" class="font-mono font-bold text-sky-700 hover:underline">{{ $row['quote'] }}</a>
                            @else
                                <span class="font-mono text-slate-600">{{ $row['quote'] }}</span>
                            @endif
                        </td>
                        <td class="text-right font-mono">{{ $row['total'] ?? '—' }}</td>
                        <td class="max-w-[240px] truncate">{{ $row['product'] }}</td>
                        <td>{{ $row['country'] }}</td>
                        <td class="text-slate-500">{{ $row['device'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-xs text-slate-400">这段时间没有下载。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
