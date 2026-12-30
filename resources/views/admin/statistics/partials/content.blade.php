{{-- 访问统计 → 文章与内容 --}}
<div class="adm-card overflow-hidden">
    <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-100 px-6 py-4">
        <div>
            <h3 class="text-sm font-extrabold text-slate-900">阅读最多的文章</h3>
            <p class="mt-0.5 text-[11px] text-slate-400">「本期阅读」是这段时间的浏览量；「累计阅读」是文章页上显示的阅读数（同一访客 24 小时内只算一次）。</p>
        </div>
        <span class="text-xs text-slate-500">本期文章阅读共 <b class="font-mono text-slate-800">{{ number_format($data['postViews']['count']) }}</b> 次</span>
    </div>
    <div class="overflow-x-auto">
        <table class="adm-table">
            <thead><tr><th>文章</th><th>分类</th><th class="text-right">本期阅读</th><th class="text-right">访客</th><th class="text-right">累计阅读</th><th class="text-right">发布日期</th></tr></thead>
            <tbody>
                @forelse ($data['posts'] as $row)
                    <tr>
                        <td class="max-w-[340px]">
                            @if ($row['url'])
                                <a href="{{ $row['url'] }}" class="block truncate font-semibold text-slate-800 hover:text-sky-700" title="{{ $row['label'] }}">{{ $row['label'] }}</a>
                            @else
                                <span @class(['block truncate font-semibold', 'text-slate-400' => $row['deleted']]) title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                            @endif
                        </td>
                        <td class="text-slate-500">{{ $row['category'] ?? '—' }}</td>
                        <td class="text-right font-mono font-bold">{{ number_format($row['count']) }}</td>
                        <td class="text-right font-mono">{{ number_format($row['visitors']) }}</td>
                        <td class="text-right font-mono text-slate-500">{{ $row['lifetime'] === null ? '—' : number_format($row['lifetime']) }}</td>
                        <td class="text-right text-slate-500">{{ $row['published_at']?->copy()->setTimezone($timezone)->format('Y-m-d') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-xs text-slate-400">这段时间没有人阅读文章。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
    <div class="adm-card p-6 xl:col-span-5">
        <h3 class="mb-4 text-sm font-extrabold text-slate-900">按博客分类 <span class="font-normal text-slate-400">· 本期阅读</span></h3>
        <x-admin.stat-bars :rows="$data['byCategory']" unit=" 次" />
    </div>
    <div class="adm-card overflow-hidden xl:col-span-7">
        <div class="border-b border-slate-100 px-6 py-4">
            <h3 class="text-sm font-extrabold text-slate-900">这段时间发布的文章</h3>
        </div>
        <table class="adm-table">
            <thead><tr><th>文章</th><th class="text-right">发布日期</th><th class="text-right">本期阅读</th><th class="text-right">累计阅读</th></tr></thead>
            <tbody>
                @forelse ($data['published'] as $row)
                    <tr>
                        <td class="max-w-[300px]">
                            @if ($row['url'])
                                <a href="{{ $row['url'] }}" class="block truncate font-semibold text-slate-800 hover:text-sky-700">{{ $row['label'] }}</a>
                            @else
                                <span class="block truncate font-semibold">{{ $row['label'] }}</span>
                            @endif
                        </td>
                        <td class="text-right text-slate-500">{{ $row['published_at']?->copy()->setTimezone($timezone)->format('Y-m-d') }}</td>
                        <td class="text-right font-mono font-bold">{{ number_format($row['count']) }}</td>
                        <td class="text-right font-mono text-slate-500">{{ number_format($row['lifetime']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-8 text-center text-xs text-slate-400">这段时间没有发布新文章。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="adm-card p-6 xl:col-span-6">
        <h3 class="mb-4 text-sm font-extrabold text-slate-900">工程案例 <span class="font-normal text-slate-400">· 浏览量</span></h3>
        <x-admin.stat-bars :rows="$data['projects']" unit=" 次" empty="这段时间没有人浏览工程案例。" />
    </div>
    <div class="adm-card p-6 xl:col-span-6">
        <h3 class="mb-4 text-sm font-extrabold text-slate-900">内容页面 <span class="font-normal text-slate-400">· 浏览量</span></h3>
        <x-admin.stat-bars :rows="$data['pages']" unit=" 次" empty="这段时间没有人浏览内容页面。" />
    </div>
</div>
