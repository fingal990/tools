{{-- 访问统计 → 总览 --}}
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ($data['cards'] as $card)
        <div class="adm-card flex items-start justify-between p-5">
            <div class="min-w-0">
                <span class="mb-1.5 block text-[11px] font-bold tracking-wider text-slate-400 uppercase">{{ $card['label'] }}</span>
                <span class="block text-3xl font-extrabold tracking-tight text-slate-900 tabular-nums">{{ number_format($card['value']) }}</span>
                <span class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <x-admin.stat-change :change="$card['change']" :previous="$card['previous']" />
                    @if ($card['hint'])
                        <span class="text-[11px] text-slate-400">{{ $card['hint'] }}</span>
                    @endif
                </span>
            </div>
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ring-1 {{ $card['tint'] }}"><x-admin.icon :name="$card['icon']" class="h-5 w-5" /></div>
        </div>
    @endforeach
    <a href="{{ route('admin.statistics.index', ['tab' => 'visitors'] + $period->query()) }}"
       class="adm-card group flex items-start justify-between p-5 transition hover:ring-sky-200"
       x-data="adminOnlineVisitors({ url: @js(route('admin.statistics.online')), count: @js($data['online']) })">
        <div class="min-w-0">
            <span class="mb-1.5 flex items-center gap-1.5 text-[11px] font-bold tracking-wider text-slate-400 uppercase">
                <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-60"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span></span>
                在线访客
            </span>
            <span class="block text-3xl font-extrabold tracking-tight text-slate-900 tabular-nums" x-text="count.toLocaleString()">{{ number_format($data['online']) }}</span>
            <span class="mt-1.5 block text-[11px] text-slate-400">最近 {{ \App\Support\Stats\Stats::ONLINE_MINUTES }} 分钟 · 每 30 秒刷新 <span class="font-bold text-sky-600 group-hover:underline">查看 →</span></span>
        </div>
        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 ring-1 ring-emerald-100"><x-admin.icon name="globe" class="h-5 w-5" /></div>
    </a>
</div>

<div class="adm-card p-6">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-900">访客与浏览量</h3>
        <span class="text-[11px] text-slate-400">点图例可以显示或隐藏一条线</span>
    </div>
    <div class="h-72">
        <canvas x-data="adminChart({ type: 'line', labels: @js($data['trafficChart']['labels']), datasets: @js($data['trafficChart']['datasets']) })" role="img" aria-label="访客与浏览量趋势图"></canvas>
    </div>
</div>

<div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
    @foreach ($data['activity'] as $card)
        <div class="adm-card p-4">
            <div class="mb-2 flex items-center gap-2">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg ring-1 {{ $card['tint'] }}"><x-admin.icon :name="$card['icon']" class="h-3.5 w-3.5" /></span>
                <span class="min-w-0 truncate text-[11px] font-bold text-slate-500" title="{{ $card['label'] }}">{{ $card['label'] }}</span>
            </div>
            <span class="block text-2xl font-extrabold tracking-tight text-slate-900 tabular-nums">{{ number_format($card['value']) }}</span>
            <x-admin.stat-change :change="$card['change']" :previous="$card['previous']" class="mt-1 block" />
            @if ($card['hint'])
                <span class="mt-0.5 block text-[10px] text-slate-400">{{ $card['hint'] }}</span>
            @endif
        </div>
    @endforeach
</div>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
    <div class="adm-card p-6 xl:col-span-7">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-extrabold text-slate-900">在线报价使用情况</h3>
            <a href="{{ route('admin.statistics.index', ['tab' => 'quotes'] + $period->query()) }}" class="text-xs font-bold text-sky-600 hover:text-sky-700">报价漏斗 →</a>
        </div>
        <div class="h-64">
            <canvas x-data="adminChart({ type: 'bar', labels: @js($data['quoteChart']['labels']), datasets: @js($data['quoteChart']['datasets']) })" role="img" aria-label="报价使用趋势图"></canvas>
        </div>
    </div>
    <div class="adm-card p-6 xl:col-span-5">
        <div class="mb-4 flex items-center justify-between">
            <h3 class="text-sm font-extrabold text-slate-900">浏览最多的商品</h3>
            <a href="{{ route('admin.statistics.index', ['tab' => 'products'] + $period->query()) }}" class="text-xs font-bold text-sky-600 hover:text-sky-700">全部 →</a>
        </div>
        <x-admin.stat-bars :rows="$data['topProducts']" unit=" 次" empty="这段时间没有人浏览商品。" />
    </div>
    <div class="adm-card p-6 xl:col-span-6">
        <div class="mb-4 flex items-center justify-between">
            <h3 class="text-sm font-extrabold text-slate-900">访问来源 <span class="font-normal text-slate-400">· 访问次数</span></h3>
            <a href="{{ route('admin.statistics.index', ['tab' => 'visitors'] + $period->query()) }}" class="text-xs font-bold text-sky-600 hover:text-sky-700">来源网站 →</a>
        </div>
        <x-admin.stat-bars :rows="$data['sources']" unit=" 次" />
    </div>
    <div class="adm-card p-6 xl:col-span-6">
        <div class="mb-4 flex items-center justify-between">
            <h3 class="text-sm font-extrabold text-slate-900">国家/地区 <span class="font-normal text-slate-400">· 访客</span></h3>
            <a href="{{ route('admin.statistics.index', ['tab' => 'visitors'] + $period->query()) }}#countries" class="text-xs font-bold text-sky-600 hover:text-sky-700">全部 →</a>
        </div>
        <x-admin.stat-bars :rows="$data['countries']" value="visitors" unit=" 人" />
    </div>
</div>
