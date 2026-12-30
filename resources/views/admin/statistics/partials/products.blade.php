{{-- 访问统计 → 商品与搜索 --}}
<div class="adm-card overflow-hidden">
    <div class="border-b border-slate-100 px-6 py-4">
        <h3 class="text-sm font-extrabold text-slate-900">浏览最多的商品</h3>
        <p class="mt-0.5 text-[11px] text-slate-400">报价相关的数字是从这个商品（箱体）开始的在线报价；商品询盘是商品页「询价」表单收到的留言。</p>
    </div>
    <div class="overflow-x-auto">
        <table class="adm-table">
            <thead>
                <tr>
                    <th>商品</th><th class="text-right">浏览量</th><th class="text-right">访客</th><th class="text-right">打开报价页</th>
                    <th class="text-right">生成报价单</th><th class="text-right">下载 PDF</th><th class="text-right">报价询盘</th><th class="text-right">商品询盘</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($data['products'] as $row)
                    <tr>
                        <td class="max-w-[320px]">
                            @if ($row['url'])
                                <a href="{{ $row['url'] }}" class="block truncate font-semibold text-slate-800 hover:text-sky-700" title="{{ $row['label'] }}">{{ $row['label'] }}</a>
                            @else
                                <span @class(['block truncate font-semibold', 'text-slate-400' => $row['deleted']]) title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                            @endif
                        </td>
                        <td class="text-right font-mono font-bold">{{ number_format($row['count']) }}</td>
                        <td class="text-right font-mono">{{ number_format($row['visitors']) }}</td>
                        @foreach (['quote_open', 'quote_create', 'quote_pdf', 'quote_inquiry', 'inquiries'] as $column)
                            <td @class(['text-right font-mono', 'text-slate-300' => $row[$column] === 0])>{{ number_format($row[$column]) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-10 text-center text-xs text-slate-400">这段时间没有人浏览商品。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
    <div class="adm-card p-6 xl:col-span-4">
        <h3 class="mb-4 text-sm font-extrabold text-slate-900">浏览最多的分类</h3>
        <x-admin.stat-bars :rows="$data['categories']" unit=" 次" empty="这段时间没有人浏览分类页。" />
    </div>
    <div class="adm-card p-6 xl:col-span-8">
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
            <h3 class="text-sm font-extrabold text-slate-900">站内搜索</h3>
            <span class="text-xs text-slate-500">共搜索 <b class="font-mono text-slate-800">{{ number_format($data['searches']['count']) }}</b> 次 · 没有结果 <b class="font-mono text-rose-600">{{ number_format($data['zeroTotal']) }}</b> 次</span>
        </div>
        <div class="grid gap-6 md:grid-cols-2">
            <div>
                <h4 class="mb-3 text-[11px] font-bold tracking-wider text-slate-400 uppercase">热门搜索词</h4>
                <x-admin.stat-bars :rows="$data['terms']" unit=" 次" empty="这段时间没有人搜索。" />
            </div>
            <div>
                <h4 class="mb-1 text-[11px] font-bold tracking-wider text-slate-400 uppercase">没有结果的搜索词</h4>
                <p class="mb-3 text-[11px] text-slate-400">顾客想找但没找到：可以考虑补充商品，或在商品名称和描述里加上这些词。</p>
                <x-admin.stat-bars :rows="$data['zeroTerms']" unit=" 次" empty="所有搜索都找到了商品。" />
            </div>
        </div>
    </div>
</div>
