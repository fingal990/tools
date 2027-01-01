@use('App\Support\Money')
@php
    $setupDone = count(array_filter(array_column($setup, 'done')));
    $setupTotal = count($setup);
    // 没有能看的步骤、或者都做完了，就不显示开店清单
    $showSetup = $setupDone < $setupTotal;
    $firstOpen = array_search(false, array_column($setup, 'done'), true);
@endphp
<x-layouts.admin title="仪表盘">
    @if ($showSetup || $todo['switch'])
        <x-slot:head>
            @if ($showSetup)
                {{-- 「暂时隐藏」过的话在页面显示前就藏起来，免得清单闪一下（components/setup-checklist.js） --}}
                <script>try { if (localStorage.getItem('adm_setup_hidden') === '1') document.documentElement.classList.add('adm-setup-hidden'); } catch (e) {}</script>
            @endif
            @if ($todo['switch'])
                {{-- 「今日待办」选过的「我的 / 全部」在页面显示前就切好，免得先闪一下另一份列表（components/today-todo.js） --}}
                <script>(function () { var scope = @js($todo['default']); try { var saved = localStorage.getItem(@js($todo['storageKey'])); if (saved === 'mine' || saved === 'all') scope = saved; } catch (e) {} if (scope === 'all') document.documentElement.classList.add('adm-todo-all'); })();</script>
            @endif
        </x-slot:head>
    @endif

    <div class="flex w-full flex-1 flex-col space-y-6">
        {{-- 欢迎横幅 + 快捷入口 --}}
        <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-slate-900 to-sky-900 p-7 text-white shadow-xl sm:p-9">
            <div class="absolute -top-16 -right-16 h-72 w-72 rounded-full bg-sky-500/20 blur-3xl"></div>
            <div class="absolute right-24 bottom-0 h-48 w-48 rounded-full bg-indigo-500/20 blur-3xl"></div>
            <div class="relative flex flex-wrap items-end justify-between gap-6">
                <div>
                    <div class="mb-2 text-[11px] font-bold tracking-[.2em] text-sky-300 uppercase">{{ now()->format('Y-m-d') }}</div>
                    <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">欢迎回来，{{ $admin->name }}</h1>
                    <p class="mt-1.5 max-w-xl text-sm text-slate-300">
                        @if ($toShipCount > 0)
                            有 {{ $toShipCount }} 笔已付款订单等待发货。
                        @elseif ($pendingReviews > 0)
                            有 {{ $pendingReviews }} 条商品评价等待审核。
                        @else
                            目前没有等待发货的订单。
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-2.5">
                    @if ($showSetup)
                        <button type="button" id="setup-checklist-show" x-data="adminSetupChecklist" @click="show()" aria-controls="setup-checklist"
                                class="hidden items-center gap-2 rounded-xl bg-sky-400/20 px-4 py-2.5 text-xs font-bold text-sky-100 ring-1 ring-sky-300/40 transition hover:bg-sky-400/30 setup-hidden:inline-flex">
                            <x-admin.icon name="sparkles" class="h-4 w-4" /> 开店清单 <span class="tabular-nums">{{ $setupDone }}/{{ $setupTotal }}</span>
                        </button>
                    @endif
                    @can('create', App\Models\Product::class)
                        <a href="{{ route('admin.products.create') }}" class="adm-btn adm-btn-secondary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加新商品</a>
                    @endcan
                    @can('viewAny', App\Models\Order::class)
                        <a href="{{ route('admin.orders.index', ['tab' => 'paid']) }}" class="adm-btn adm-btn-on-dark"><x-admin.icon name="truck" class="h-4 w-4" /> 待发货订单 {{ $toShipCount }}</a>
                    @endcan
                    @if ($can['reviews'] && $pendingReviews > 0)
                        <a href="{{ route('admin.reviews.index') }}" class="adm-btn adm-btn-on-dark"><x-admin.icon name="star" class="h-4 w-4" /> 待审核评价 {{ $pendingReviews }}</a>
                    @endif
                    @if ($admin->hasPermission(App\Enums\AdminPermission::SettingsView))
                        <a href="{{ route('admin.settings.edit') }}" class="adm-btn adm-btn-on-dark"><x-admin.icon name="cog" class="h-4 w-4" /> 店铺设置</a>
                    @endif
                </div>
            </div>
        </div>

        @if ($todo['columns'] !== [])
            @include('admin.partials.today-todo', ['todo' => $todo])
        @endif

        @if ($showSetup)
            {{-- 开店清单：每一步按目标页面的权限显示（App\Support\Admin\SetupChecklist） --}}
            <section id="setup-checklist" tabindex="-1" aria-labelledby="setup-checklist-title" x-data="adminSetupChecklist"
                     class="adm-card overflow-hidden outline-none setup-hidden:hidden">
                <div class="border-b border-slate-100 px-5 py-5 sm:px-6">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 flex-1 items-start gap-3">
                            <div class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-600 ring-1 ring-sky-100 sm:flex"><x-admin.icon name="sparkles" class="h-5 w-5" /></div>
                            <div class="min-w-0">
                                <h2 id="setup-checklist-title" class="text-sm font-extrabold text-slate-900">开店清单</h2>
                                <p class="mt-0.5 text-xs text-slate-500">做完这些事，店铺就可以开门迎客了。做完的步骤会自动打勾。</p>
                            </div>
                        </div>
                        <button type="button" @click="hide()" aria-controls="setup-checklist" class="adm-btn adm-btn-ghost adm-btn-sm shrink-0">
                            <x-admin.icon name="x" class="h-3.5 w-3.5" /> 暂时隐藏
                        </button>
                    </div>
                    <div class="mt-4 flex items-center gap-3">
                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-label="开店清单进度"
                             aria-valuemin="0" aria-valuemax="{{ $setupTotal }}" aria-valuenow="{{ $setupDone }}">
                            <div class="h-full rounded-full bg-gradient-to-r from-sky-400 to-sky-600" style="width: {{ (int) round($setupDone / $setupTotal * 100) }}%"></div>
                        </div>
                        <span class="shrink-0 text-xs font-bold text-slate-600 tabular-nums">已完成 {{ $setupDone }} / {{ $setupTotal }}</span>
                    </div>
                </div>
                <ol class="grid gap-2 p-4 sm:p-5 xl:grid-cols-2">
                    @foreach ($setup as $i => $step)
                        @if ($step['done'])
                            <li class="flex items-center gap-3 rounded-xl bg-slate-50 px-4 py-3">
                                <x-admin.icon name="check-circle" class="h-5 w-5 shrink-0 text-emerald-500" />
                                <span class="min-w-0 text-[13px] font-semibold text-slate-400">{{ $step['title'] }}<span class="sr-only">（已完成）</span></span>
                            </li>
                        @else
                            <li @class([
                                'flex items-start gap-3 rounded-xl border px-4 py-3',
                                'border-sky-200 bg-sky-50/60' => $i === $firstOpen,
                                'border-slate-200/80 bg-white' => $i !== $firstOpen,
                            ])>
                                <span class="mt-px flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-extrabold text-slate-500 ring-1 ring-slate-300">{{ $i + 1 }}</span>
                                <div class="flex min-w-0 flex-1 flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                                    <div class="min-w-0">
                                        <p class="text-[13px] font-bold text-slate-800">{{ $step['title'] }}</p>
                                        <p class="mt-0.5 text-xs leading-relaxed text-slate-500">{{ $step['hint'] }}</p>
                                    </div>
                                    <a href="{{ $step['url'] }}" @class(['adm-btn adm-btn-sm shrink-0 self-start sm:self-center', 'adm-btn-primary' => $i === $firstOpen, 'adm-btn-secondary' => $i !== $firstOpen])>
                                        去设置 <x-admin.icon name="arrow-right" class="h-3.5 w-3.5" />
                                    </a>
                                </div>
                            </li>
                        @endif
                    @endforeach
                </ol>
            </section>
        @endif

        @if ($can['statistics'])
            {{-- 访问统计：今天 --}}
            <div class="grid grid-cols-2 gap-4 sm:gap-5 xl:grid-cols-4">
                @foreach ($visits as $card)
                    <a href="{{ route('admin.statistics.index', $card['tab'] === 'overview' ? ['period' => 'today'] : ['tab' => $card['tab'], 'period' => 'today']) }}" class="adm-card group flex items-start justify-between p-5 transition hover:ring-sky-200">
                        <div class="min-w-0">
                            <span class="mb-1.5 block truncate text-[11px] font-bold tracking-wider text-slate-400 uppercase">{{ $card['label'] }}</span>
                            <span class="text-3xl font-extrabold tracking-tight text-slate-900 tabular-nums">{{ number_format($card['value']) }}</span>
                            <span class="mt-1.5 block truncate text-[11px] font-medium text-slate-500">{{ $card['hint'] }}</span>
                        </div>
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ring-1 {{ $card['tint'] }}"><x-admin.icon :name="$card['icon']" class="h-5 w-5" /></div>
                    </a>
                @endforeach
            </div>
        @endif

        @if ($can['reports'])
            {{-- 销售概况 --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5 xl:grid-cols-4">
                @foreach ($kpis as $kpi)
                    <div class="adm-card flex items-start justify-between p-5 sm:p-6">
                        <div class="min-w-0">
                            <span class="mb-1.5 block text-[11px] font-bold tracking-wider text-slate-400 uppercase">{{ $kpi['label'] }}</span>
                            <span class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $kpi['value'] }}</span>
                            @if ($kpi['change'] === null)
                                <span class="mt-1.5 block truncate text-[11px] font-medium text-slate-500">{{ $kpi['hint'] }}</span>
                            @else
                                <span @class(['mt-1.5 block text-[11px] font-bold', 'text-emerald-600' => $kpi['change'] >= 0, 'text-rose-600' => $kpi['change'] < 0])>
                                    {{ $kpi['change'] >= 0 ? '▲' : '▼' }} 较前 30 天{{ $kpi['change'] >= 0 ? '增长' : '下降' }} {{ abs($kpi['change']) }}%
                                </span>
                            @endif
                        </div>
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl ring-1 {{ $kpi['tint'] }}"><x-admin.icon :name="$kpi['icon']" class="h-5 w-5" /></div>
                    </div>
                @endforeach
            </div>

            <div class="adm-card p-6">
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="text-sm font-extrabold text-slate-900">近 30 天每日营业额</h3>
                    <span class="text-[11px] text-slate-400">{{ config('shop.currency') }}，不含已取消和已退款订单</span>
                </div>
                <div class="h-64">
                    <canvas x-data="adminLineChart({ labels: @js($chart['labels']), values: @js($chart['values']), label: '营业额', prefix: '$' })" aria-label="近 30 天每日营业额折线图" role="img"></canvas>
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
            @if ($can['fulfill'])
                <div @class(['adm-card overflow-hidden', 'xl:col-span-7' => $can['catalog'], 'xl:col-span-12' => ! $can['catalog']])>
                    <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                        <h3 class="text-sm font-extrabold text-slate-900">待发货订单 <span class="font-normal text-slate-400">· 付款最早的排在前面</span></h3>
                        <a href="{{ route('admin.orders.index', ['tab' => 'paid']) }}" class="inline-flex items-center gap-1 text-xs font-bold text-sky-600 hover:text-sky-700">查看全部 <x-admin.icon name="arrow-right" class="h-3.5 w-3.5" /></a>
                    </div>
                    <table class="adm-table">
                        <thead><tr><th>订单号</th><th>付款时间</th><th>顾客</th><th class="text-right">金额</th></tr></thead>
                        <tbody>
                            @forelse ($toShip as $order)
                                <tr>
                                    <td><a href="{{ route('admin.orders.show', $order) }}" class="font-mono font-bold text-sky-700 hover:underline">#{{ $order->number }}</a></td>
                                    <td class="text-slate-500">{{ $order->paid_at?->diffForHumans() }}</td>
                                    <td class="max-w-[200px] truncate">{{ $order->email }}</td>
                                    <td class="text-right font-mono font-bold">{{ Money::format($order->total) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-10 text-center text-xs text-slate-400">没有等待发货的订单 🎉</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($can['catalog'])
                <div @class(['adm-card overflow-hidden', 'xl:col-span-5' => $can['fulfill'], 'xl:col-span-6' => ! $can['fulfill']])>
                    <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                        <h3 class="text-sm font-extrabold text-slate-900">低库存商品 <span class="font-normal text-slate-400">· 在售且 ≤ {{ $threshold }} 件</span></h3>
                        <a href="{{ route('admin.products.index', ['tab' => 'low_stock']) }}" class="inline-flex items-center gap-1 text-xs font-bold text-sky-600 hover:text-sky-700">查看全部 <x-admin.icon name="arrow-right" class="h-3.5 w-3.5" /></a>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        @forelse ($lowStock as $product)
                            <li class="flex items-center justify-between gap-3 px-6 py-3 text-[13px]">
                                <a href="{{ route('admin.products.edit', $product) }}" class="min-w-0 truncate font-semibold text-slate-800 hover:text-sky-700">{{ $product->name_zh ?: $product->name }}</a>
                                <span class="shrink-0 text-right text-xs text-slate-500">
                                    @if ($product->hasVariants())
                                        {{ $product->variants->filter(fn ($v) => $v->quantity <= $threshold)->map(fn ($v) => ($v->name_zh ?: $v->name).': '.$v->quantity)->implode('，') }}
                                    @else
                                        <x-admin.badge :color="$product->quantity <= 0 ? 'danger' : 'warning'" class="font-mono">{{ $product->quantity }}</x-admin.badge>
                                    @endif
                                </span>
                            </li>
                        @empty
                            <li class="px-6 py-10 text-center text-xs text-slate-400">所有在售商品库存充足。</li>
                        @endforelse
                    </ul>
                </div>

                <div @class(['adm-card p-6', 'xl:col-span-12' => $can['fulfill'], 'xl:col-span-6' => ! $can['fulfill']])>
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="text-sm font-extrabold text-slate-900">商品资料健康度 <span class="font-normal text-slate-400">· 共 {{ $health['total'] }} 个商品</span></h3>
                        <a href="{{ route('admin.products.index') }}" class="text-xs font-bold text-sky-600 hover:text-sky-700">打开商品管理 →</a>
                    </div>
                    <div class="grid gap-x-10 gap-y-6 lg:grid-cols-2">
                        <div class="space-y-4">
                            @foreach ($health['checks'] as $check)
                                <div>
                                    <div class="mb-1.5 flex items-center justify-between text-xs">
                                        <span class="font-semibold text-slate-700">{{ $check['label'] }}</span>
                                        <span class="font-mono font-bold text-slate-500">{{ $check['count'] }} · {{ $check['pct'] }}%</span>
                                    </div>
                                    <div class="h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full {{ $check['bar'] }}" style="width: {{ $check['pct'] }}%"></div></div>
                                </div>
                            @endforeach
                        </div>
                        <div>
                            <h4 class="mb-3 text-[11px] font-bold tracking-wider text-slate-400 uppercase">商品最多的分类</h4>
                            <div class="space-y-3">
                                @forelse ($health['categories'] as $category)
                                    <a href="{{ route('admin.products.index', ['category' => $category->id]) }}" class="group block">
                                        <div class="mb-1.5 flex items-center justify-between gap-2 text-xs">
                                            <span class="truncate font-semibold text-slate-700 group-hover:text-sky-700">{{ $category->name_zh ?: $category->name }}</span>
                                            <span class="font-mono font-bold text-slate-500">{{ $category->products_count }}</span>
                                        </div>
                                        <div class="h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-gradient-to-r from-sky-400 to-sky-600" style="width: {{ (int) round($category->products_count / $health['max'] * 100) }}%"></div></div>
                                    </a>
                                @empty
                                    <p class="text-xs text-slate-400">还没有分类。</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-layouts.admin>
