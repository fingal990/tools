{{-- 访问统计 → 访客与来源 --}}
<div class="adm-card overflow-hidden" x-data="adminOnlineVisitors({ url: @js(route('admin.statistics.online')), count: @js(count($data['online'])), visitors: @js($data['online']) })">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
        <h3 class="flex items-center gap-2 text-sm font-extrabold text-slate-900">
            <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-60"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span></span>
            现在在线 <span class="font-mono text-emerald-600" x-text="count">{{ count($data['online']) }}</span>
            <span class="font-normal text-slate-400">· 最近 {{ \App\Support\Stats\Stats::ONLINE_MINUTES }} 分钟有动作的访客，每 30 秒刷新</span>
        </h3>
        <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" @click="refresh()" :disabled="loading"><x-admin.icon name="refresh" class="h-3.5 w-3.5" /> 刷新</button>
    </div>
    <div class="max-h-80 overflow-y-auto">
        <table class="adm-table">
            <thead><tr><th>正在看的页面</th><th>国家/地区</th><th>设备</th><th>来源</th><th class="text-right">最后动作</th></tr></thead>
            <tbody>
                <template x-for="(visitor, index) in visitors" :key="index">
                    <tr>
                        <td class="max-w-[320px] truncate font-mono text-xs" x-text="visitor.path"></td>
                        <td x-text="visitor.country"></td>
                        <td x-text="visitor.device"></td>
                        <td class="max-w-[220px] truncate" x-text="visitor.source"></td>
                        <td class="text-right text-slate-500" x-text="visitor.seen"></td>
                    </tr>
                </template>
                <tr x-show="visitors.length === 0" @if (count($data['online']) > 0) x-cloak @endif>
                    <td colspan="5" class="py-8 text-center text-xs text-slate-400">现在没有访客在线。</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
    <div class="adm-card p-6">
        <h3 class="mb-1 text-sm font-extrabold text-slate-900">访问来源</h3>
        <p class="mb-4 text-[11px] text-slate-400">按每次访问的第一页判断：带 utm_source 的链接算推广活动；没有来源网址（直接输入、收藏夹、App 里打开）算直接访问。</p>
        <table class="adm-table">
            <thead><tr><th>来源</th><th class="text-right">访问次数</th><th class="text-right">占比</th><th class="text-right">访客</th></tr></thead>
            <tbody>
                @foreach ($data['sources'] as $row)
                    <tr>
                        <td class="font-semibold">{{ $row['label'] }}</td>
                        <td class="text-right font-mono">{{ number_format($row['count']) }}</td>
                        <td class="text-right font-mono text-slate-500">{{ $row['share'] }}%</td>
                        <td class="text-right font-mono">{{ number_format($row['visitors']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="adm-card p-6">
        <h3 class="mb-4 text-sm font-extrabold text-slate-900">来源网站、搜索引擎和社交媒体 <span class="font-normal text-slate-400">· 访问次数</span></h3>
        <x-admin.stat-bars :rows="$data['referrers']" unit=" 次" empty="这段时间的访问都没有来源网站（直接访问）。" />
    </div>
</div>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
    <div id="countries" class="adm-card scroll-mt-32 p-6 xl:col-span-7">
        <h3 class="mb-4 text-sm font-extrabold text-slate-900">国家/地区 <span class="font-normal text-slate-400">· 按访客排序</span></h3>
        <div class="max-h-[28rem] overflow-y-auto">
            <table class="adm-table">
                <thead><tr><th>国家/地区</th><th class="text-right">访客</th><th class="text-right">占比</th><th class="text-right">浏览量</th></tr></thead>
                <tbody>
                    @forelse ($data['countries'] as $row)
                        <tr>
                            <td class="font-semibold">@if ($row['key'] !== '')<span class="mr-1.5 font-mono text-[11px] text-slate-400">{{ $row['key'] }}</span>@endif{{ $row['label'] }}</td>
                            <td class="text-right font-mono">{{ number_format($row['visitors']) }}</td>
                            <td class="text-right font-mono text-slate-500">{{ $row['share'] }}%</td>
                            <td class="text-right font-mono">{{ number_format($row['count']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-8 text-center text-xs text-slate-400">这段时间没有数据。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="space-y-6 xl:col-span-5">
        <div class="adm-card p-6">
            <h3 class="mb-4 text-sm font-extrabold text-slate-900">设备 <span class="font-normal text-slate-400">· 访客</span></h3>
            @if (array_sum(array_column($data['devices'], 'visitors')) > 0)
                <div class="h-44">
                    <canvas x-data="adminChart({ type: 'doughnut', labels: @js($data['deviceChart']['labels']), datasets: @js($data['deviceChart']['datasets']) })" role="img" aria-label="设备占比"></canvas>
                </div>
                <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                    @foreach ($data['devices'] as $row)
                        <div class="rounded-xl bg-slate-50 px-2 py-2">
                            <dt class="text-[11px] font-bold text-slate-500">{{ $row['label'] }}</dt>
                            <dd class="font-mono text-sm font-extrabold text-slate-800">{{ $row['share'] }}%</dd>
                            <dd class="text-[10px] text-slate-400">{{ number_format($row['visitors']) }} 人</dd>
                        </div>
                    @endforeach
                </dl>
            @else
                <p class="py-6 text-center text-xs text-slate-400">这段时间没有数据。</p>
            @endif
        </div>
        <div class="adm-card p-6">
            <h3 class="mb-4 text-sm font-extrabold text-slate-900">浏览器 <span class="font-normal text-slate-400">· 访客</span></h3>
            <x-admin.stat-bars :rows="$data['browsers']" value="visitors" unit=" 人" />
        </div>
    </div>
</div>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
    <div class="adm-card p-6">
        <h3 class="mb-4 text-sm font-extrabold text-slate-900">浏览最多的页面</h3>
        <x-admin.stat-paths :rows="$data['pages']" count-label="浏览量" />
    </div>
    <div class="adm-card p-6">
        <h3 class="mb-1 text-sm font-extrabold text-slate-900">着陆页</h3>
        <p class="mb-4 text-[11px] text-slate-400">访客进入网站时看到的第一页。</p>
        <x-admin.stat-paths :rows="$data['entries']" count-label="访问次数" />
    </div>
</div>

<div class="adm-card p-6">
    <h3 class="mb-1 text-sm font-extrabold text-slate-900">推广活动</h3>
    <p class="mb-4 text-[11px] text-slate-400">链接里的 utm_campaign（没有时用 utm_source），例如 https://你的域名/?utm_source=newsletter&amp;utm_campaign=spring。</p>
    <x-admin.stat-bars :rows="$data['campaigns']" unit=" 次" empty="这段时间没有带 utm 参数的访问。" />
</div>
