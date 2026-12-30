{{-- 访问统计 → 在线报价 --}}
<div class="adm-card p-6">
    <h3 class="mb-1 text-sm font-extrabold text-slate-900">报价漏斗</h3>
    <p class="mb-5 text-[11px] text-slate-400">每一步的人数（每天去重后相加）和占「打开报价页」的比例。计算过报价每人每天只算一次，改尺寸重新计算不重复计数。</p>
    @php($top = max(1, (int) ($data['steps'][0]['visitors'] ?? 0), (int) collect($data['steps'])->max('visitors')))
    <div class="space-y-3">
        @foreach ($data['steps'] as $index => $step)
            <div class="grid grid-cols-12 items-center gap-3">
                <div class="col-span-4 text-xs font-bold text-slate-700 sm:col-span-3">
                    <span class="mr-1.5 inline-flex h-5 w-5 items-center justify-center rounded-full bg-slate-900 text-[10px] text-white">{{ $index + 1 }}</span>{{ $step['label'] }}
                </div>
                <div class="col-span-4 sm:col-span-6">
                    <div class="h-7 overflow-hidden rounded-lg bg-slate-100">
                        <div class="h-full rounded-lg bg-gradient-to-r from-amber-400 to-orange-500" style="width: {{ max(1, (int) round($step['visitors'] / $top * 100)) }}%"></div>
                    </div>
                </div>
                <div class="col-span-4 text-right text-xs sm:col-span-3">
                    <span class="font-mono font-bold text-slate-800">{{ number_format($step['visitors']) }}</span> <span class="text-slate-500">人</span>
                    <span class="ml-1.5 inline-block min-w-[3.5rem] rounded-md bg-amber-50 px-1.5 py-0.5 text-center font-mono font-bold text-amber-700">{{ $step['rate'] === null ? '—' : $step['rate'].'%' }}</span>
                    @if ($step['count'] !== $step['visitors'])
                        <span class="block text-[10px] text-slate-400">共 {{ number_format($step['count']) }} 次</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>

<div class="adm-card p-6">
    <h3 class="mb-4 text-sm font-extrabold text-slate-900">报价趋势</h3>
    <div class="h-64">
        <canvas x-data="adminChart({ type: 'line', labels: @js($data['chart']['labels']), datasets: @js($data['chart']['datasets']) })" role="img" aria-label="报价趋势图"></canvas>
    </div>
</div>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
    <div class="adm-card overflow-hidden xl:col-span-12">
        <div class="border-b border-slate-100 px-6 py-4">
            <h3 class="text-sm font-extrabold text-slate-900">按箱体</h3>
            <p class="mt-0.5 text-[11px] text-slate-400">「报价单」和「平均金额」来自报价单记录（共 {{ number_format($data['savedTotal']) }} 张，含机器人生成的）；其余是访客的操作次数。</p>
        </div>
        <div class="overflow-x-auto">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>箱体</th><th class="text-right">打开报价页</th><th class="text-right">计算（人）</th><th class="text-right">生成报价单</th>
                        <th class="text-right">下载 PDF</th><th class="text-right">询盘</th><th class="text-right">加入购物车</th><th class="text-right">报价单</th><th class="text-right">平均金额</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($data['cabinets'] as $row)
                        <tr>
                            <td class="max-w-[380px]">
                                @if ($row['url'])
                                    <a href="{{ $row['url'] }}" class="block truncate font-semibold text-slate-800 hover:text-sky-700" title="{{ $row['label'] }}">{{ $row['label'] }}</a>
                                @else
                                    <span @class(['block truncate font-semibold', 'text-slate-400' => $row['deleted']]) title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                                @endif
                            </td>
                            @foreach (['quote_open', 'quote_calculate', 'quote_create', 'quote_pdf', 'quote_inquiry', 'quote_cart', 'saved'] as $column)
                                <td class="text-right font-mono">{{ number_format($row[$column] ?? 0) }}</td>
                            @endforeach
                            <td class="text-right font-mono text-slate-600">{{ $row['average'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-xs text-slate-400">这段时间没有人使用在线报价。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="adm-card p-6 xl:col-span-6">
        <h3 class="mb-1 text-sm font-extrabold text-slate-900">询盘国家/地区</h3>
        <p class="mb-4 text-[11px] text-slate-400">客户在报价询盘表单里选择的国家。</p>
        <x-admin.stat-bars :rows="$data['inquiryCountries']" unit=" 个" empty="这段时间没有报价询盘。" />
    </div>
</div>
