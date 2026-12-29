@php
    use App\Support\Stats\StatsPeriod;

    $groupLabel = ['day' => '按天', 'week' => '按周（周一至周日）', 'month' => '按月'][$period->grouping()];
    $tabUrl = fn (string $key) => route('admin.statistics.index', ['tab' => $key === 'overview' ? null : $key] + $period->query());
    $presetUrl = fn (string $preset) => route('admin.statistics.index', ['tab' => $tab === 'overview' ? null : $tab, 'period' => $preset === StatsPeriod::DEFAULT_PRESET ? null : $preset]);
    $showsPeriod = $tab !== 'settings';
@endphp
<x-layouts.admin title="访问统计">
    <div class="w-full space-y-6">
        <x-admin.page-header title="访问统计" description="匿名统计前台访问：不保存 IP、不使用 Cookie，不计爬虫和已登录的管理员。日期按 {{ $timezone === 'Asia/Shanghai' ? '北京时间' : $timezone }} 计算。">
            <x-slot:actions>
                @if ($canExport && $showsPeriod)
                    <a href="{{ route('admin.statistics.export', ['tab' => $tab] + $period->query()) }}" class="adm-btn adm-btn-secondary">
                        <x-admin.icon name="download" class="h-4 w-4" /> 导出 CSV
                    </a>
                @endif
                <a href="{{ route('home') }}" target="_blank" rel="noopener" class="adm-btn adm-btn-ghost">
                    <x-admin.icon name="external" class="h-4 w-4" /> 查看前台
                </a>
            </x-slot:actions>
        </x-admin.page-header>

        {{-- 标签和日期范围：滚动时固定在顶部（负 top 抵消 .adm-main 的内边距） --}}
        {{-- 手机上不固定：标签和日期两行太占屏幕 --}}
        <div class="z-20 -mx-4 space-y-2 bg-[#f4f7fa]/95 px-4 py-2 backdrop-blur sm:sticky sm:-top-8 sm:-mx-8 sm:px-8 sm:py-3">
            <div class="adm-card flex flex-wrap items-center justify-between gap-2 rounded-2xl p-1.5">
                <nav class="flex gap-1 overflow-x-auto" aria-label="统计分类">
                    @foreach ($tabs as $key => [$label, $icon])
                        <a href="{{ $tabUrl($key) }}" @if ($tab === $key) aria-current="page" @endif
                           @class([
                               'inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-xl px-3.5 py-2 text-[13px] font-bold transition',
                               'bg-slate-900 text-white shadow-md shadow-slate-900/20 ring-2 ring-sky-600' => $tab === $key,
                               'text-slate-600 hover:bg-slate-100 hover:text-slate-900' => $tab !== $key,
                           ])>
                            <x-admin.icon :name="$icon" class="h-4 w-4" /> {{ $label }}
                        </a>
                    @endforeach
                </nav>
            </div>

            @if ($showsPeriod)
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="日期范围">
                        @foreach (StatsPeriod::PRESETS as $key => $label)
                            @continue($key === 'custom')
                            <a href="{{ $presetUrl($key) }}" @if ($period->preset === $key) aria-current="true" @endif
                               @class([
                                   'rounded-full px-3 py-1.5 text-xs font-bold transition',
                                   'bg-sky-600 text-white shadow-sm' => $period->preset === $key,
                                   'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' => $period->preset !== $key,
                               ])>{{ $label }}</a>
                        @endforeach
                        <form method="GET" action="{{ route('admin.statistics.index') }}" class="flex flex-wrap items-center gap-1.5"
                              x-data="{ open: @js($period->preset === 'custom') }">
                            @if ($tab !== 'overview')
                                <input type="hidden" name="tab" value="{{ $tab }}">
                            @endif
                            <input type="hidden" name="period" value="custom">
                            <button type="button" x-show="! open" @click="open = true" @class([
                                'rounded-full px-3 py-1.5 text-xs font-bold ring-1 transition',
                                'bg-sky-600 text-white ring-sky-600' => $period->preset === 'custom',
                                'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50' => $period->preset !== 'custom',
                            ]) @if ($period->preset === 'custom') x-cloak @endif>自定义…</button>
                            <span x-show="open" class="flex flex-wrap items-center gap-1.5" @if ($period->preset !== 'custom') x-cloak @endif>
                                <label class="sr-only" for="stats-from">开始日期</label>
                                <input id="stats-from" type="date" name="from" value="{{ $period->fromDay() }}" max="{{ now($timezone)->toDateString() }}" class="adm-input h-8 w-[9.5rem] py-1 text-xs">
                                <span class="text-xs text-slate-400">至</span>
                                <label class="sr-only" for="stats-to">结束日期</label>
                                <input id="stats-to" type="date" name="to" value="{{ $period->toDay() }}" max="{{ now($timezone)->toDateString() }}" class="adm-input h-8 w-[9.5rem] py-1 text-xs">
                                <button type="submit" class="adm-btn adm-btn-primary adm-btn-sm">查看</button>
                            </span>
                        </form>
                    </div>
                    <p class="text-xs text-slate-500">
                        <span class="font-bold text-slate-700">{{ $period->label() }}</span>
                        · {{ $period->days() }} 天 · {{ $groupLabel }} · 和上一期（{{ $period->previous()->label() }}）对比
                    </p>
                </div>
            @endif
        </div>

        @if ($showsPeriod && in_array($geo['state'], ['missing', 'broken', 'stale', 'expired'], true) && in_array($tab, ['overview', 'visitors', 'pdf'], true))
            @php
                $geoMessage = match ($geo['state']) {
                    'missing' => '还没有国家数据库，访客的国家/地区显示为「未知」。',
                    'broken' => '国家数据库文件损坏，暂时不能识别访客的国家/地区。',
                    'stale' => '国家数据库已经 '.$geo['age_days'].' 天没有更新，请检查定时任务和 MaxMind 账号。',
                    'expired' => '国家数据库已经 '.$geo['age_days'].' 天没有更新，按 GeoLite2 许可已停止使用，国家/地区显示为「未知」。',
                };
            @endphp
            <div @class([
                'flex flex-wrap items-center justify-between gap-3 rounded-2xl px-5 py-3 text-xs ring-1',
                'bg-amber-50 text-amber-800 ring-amber-200' => $geo['state'] !== 'missing',
                'bg-slate-50 text-slate-600 ring-slate-200' => $geo['state'] === 'missing',
            ])>
                <span class="inline-flex items-center gap-2"><x-admin.icon name="globe" class="h-4 w-4" /> {{ $geoMessage }}</span>
                @if ($canSeeSettings)
                    <a href="{{ route('admin.statistics.index', ['tab' => 'settings']) }}" class="font-bold text-sky-700 hover:underline">打开统计设置 →</a>
                @else
                    <span class="text-slate-500">请超级管理员在「访问统计 → 设置」里处理。</span>
                @endif
            </div>
        @endif

        @if ($showsPeriod && ! $hasData)
            <div class="adm-card flex flex-col items-center gap-2 px-6 py-14 text-center">
                <x-admin.icon name="chart" class="h-8 w-8 text-slate-300" />
                <h3 class="text-sm font-extrabold text-slate-800">还没有访问数据</h3>
                <p class="max-w-md text-xs leading-relaxed text-slate-500">前台有人访问后，这里会显示访客、浏览量、报价和 PDF 下载等数据。已登录的管理员浏览前台不计入，请用另一个浏览器或无痕窗口测试。</p>
            </div>
        @endif

        @include('admin.statistics.partials.'.$tab)

        @if ($showsPeriod)
            <p class="text-[11px] leading-relaxed text-slate-400">
                「访客」是每天的独立访客数相加：为了不使用 Cookie，访客编号每天更换，同一个人在两天里访问算两位访客。
                「访问次数」：30 分钟没有操作，或从另一个网站重新进入，算新的一次。明细保留 {{ \App\Support\Stats\Stats::KEEP_DAYS }} 天，每天的汇总一直保留。
            </p>
        @endif
    </div>
</x-layouts.admin>
