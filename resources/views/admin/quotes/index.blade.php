@use('App\Enums\QuoteStatus')
@use('App\Http\Controllers\Admin\QuoteController')
@php
    $listAdmin = auth('admin')->user();
    $canDelete = $listAdmin->can('deleteAny', App\Models\Quote::class);
    $canUpdate = $listAdmin->can('update', App\Models\Quote::class);
    $canBulk = $canDelete || $canUpdate;
    // 「全部状态」和左边负责人的「全部」区分开
    $tabs = ['all' => ['全部状态', $counts['all']]];
    foreach (QuoteStatus::cases() as $status) {
        $tabs[$status->value] = [$status->shortLabel(), $counts[$status->value]];
    }
    $scopeTabs = collect(QuoteController::SCOPES)->map(fn (string $label, string $key) => [$label, $scopeCounts[$key]])->all();
    // 按某个负责人筛选时「全部」标签亮着，人在「全部」下面的负责人下拉框里选
    $byPerson = ! array_key_exists($scope, QuoteController::SCOPES);
    $scopeTab = $byPerson ? 'all' : $scope;
@endphp
<x-layouts.admin title="报价单">
    <div class="w-full space-y-6">
        <x-admin.page-header title="报价单" description="顾客用前台「在线报价」生成的报价单。提交询盘后状态变成「新询盘」，发邮件到线索通知邮箱，并轮流分配给打开了「接收新线索」的同事；跟进后改成已联系、已成交或已关闭。">
            <x-slot:actions>
                @can('export', App\Models\Quote::class)
                    <a href="{{ route('admin.quotes.export', [...request()->only(['status', 'q', 'sort', 'dir']), 'assignee' => $scope]) }}" class="adm-btn adm-btn-secondary"><x-admin.icon name="download" class="h-4 w-4" /> 导出 CSV</a>
                @endcan
                <a href="{{ route('quote.create') }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 前台报价器</a>
            </x-slot:actions>
        </x-admin.page-header>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
            <x-admin.tabs param="assignee" :tabs="$scopeTabs" :default="$defaultScope" :current="$scopeTab" aria-label="负责人" />
            <span class="hidden h-5 w-px bg-slate-300 sm:block" aria-hidden="true"></span>
            <x-admin.tabs param="status" :tabs="$tabs" aria-label="状态" />
        </div>

        <x-admin.filter-bar placeholder="搜索报价单号、姓名、邮箱、公司或电话…" :keep="$scopeTab === 'all' ? ['status'] : ['status', 'assignee']"
                              :reset-keep="$byPerson ? ['status'] : ['status', 'assignee']" :filters="$byPerson ? ['assignee'] : []">
            @if ($scopeTab === 'all')
                <select name="assignee" class="adm-input w-auto py-2.5" onchange="this.form.submit()" aria-label="负责人">
                    <option value="all">全部负责人</option>
                    @foreach ($assignees as $assignee)
                        <option value="{{ $assignee->id }}" @selected($scope === (string) $assignee->id)>{{ $assignee->name }}</option>
                    @endforeach
                </select>
            @endif
        </x-admin.filter-bar>

        <div x-data="adminBulk(@js($quotes->pluck('id')))">
            <x-admin.table :paginator="$quotes" :empty="$scope === 'mine' ? '还没有分配给你的报价单' : '还没有报价单'"
                           :empty-hint="$scope === 'mine' ? '顾客第一次提交询盘的报价单，在打开了「接收新线索」的同事之间轮流分配。点「全部」或「未分配」查看其他报价单。' : '顾客在前台在线报价页生成报价单后会出现在这里。'">
                <x-slot:toolbar>
                    @if ($canBulk)
                        <x-admin.bulk-bar :delete="$canDelete ? route('admin.quotes.bulk-destroy') : null" label="张报价单" confirm="删除后无法恢复，跟进记录会一起删除，顾客的报价链接也会失效。">
                            @if ($canUpdate)
                                <x-admin.bulk-assign :assignees="$assignees" :action="route('admin.quotes.bulk-assign')" />
                            @endif
                        </x-admin.bulk-bar>
                    @endif
                </x-slot:toolbar>
                <x-slot:head>
                    @if ($canBulk)
                        <th class="w-10"><input type="checkbox" @change="toggleAll()" :checked="allSelected" aria-label="全选"></th>
                    @endif
                    <th>报价单</th>
                    <th>顾客</th>
                    <th>屏幕</th>
                    <th class="text-right"><x-admin.sort-link column="total" label="合计" :current="$sort" /></th>
                    <th>负责人</th>
                    <th>状态</th>
                    <th><x-admin.sort-link column="created" label="生成时间" :current="$sort" /></th>
                    <th class="w-24 text-right">操作</th>
                </x-slot:head>
                @foreach ($quotes as $quote)
                    @php($s = $quote->summary)
                    <tr @class(['bg-amber-50/40' => $quote->status === QuoteStatus::Submitted])>
                        @if ($canBulk)
                            <td><input type="checkbox" x-model.number="selected" value="{{ $quote->id }}" aria-label="选择报价单 {{ $quote->number }}"></td>
                        @endif
                        <td class="whitespace-nowrap"><a href="{{ route('admin.quotes.show', $quote) }}" class="font-mono font-bold text-slate-800 hover:text-sky-700">{{ $quote->number }}</a></td>
                        <td>
                            @if ($quote->isSubmitted())
                                <span class="block font-semibold text-slate-800">{{ $quote->name }}</span>
                                <span class="block text-[11px] text-slate-400">{{ $quote->email }}{{ $quote->company ? ' · '.$quote->company : '' }}</span>
                            @else
                                <span class="text-[12px] text-slate-400">未提交询盘</span>
                            @endif
                        </td>
                        <td class="max-w-[260px]">
                            <span class="block truncate text-slate-700">{{ $s['product_name'] ?? '' }}</span>
                            <span class="block text-[11px] text-slate-400">P{{ $s['pixel_pitch'] ?? '' }} · {{ $s['columns'] ?? '' }}×{{ $s['rows'] ?? '' }} = {{ $s['cabinets'] ?? '' }} 个箱体</span>
                        </td>
                        <td class="text-right font-mono font-bold text-slate-900">{{ App\Support\Money::format($quote->total) }}</td>
                        <td @class(['text-[13px] whitespace-nowrap', 'text-slate-600' => $quote->assignee, 'text-slate-400' => ! $quote->assignee])>{{ $quote->assignee?->name ?? '未分配' }}</td>
                        <td><x-admin.badge :color="$quote->status->color()">{{ $quote->status->shortLabel() }}</x-admin.badge></td>
                        <td class="text-slate-500" title="{{ $quote->created_at?->format('Y-m-d H:i:s') }}">{{ $quote->created_at?->diffForHumans() }}</td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                <a href="{{ route('admin.quotes.show', $quote) }}" class="adm-icon-btn" title="查看" aria-label="查看"><x-admin.icon name="eye" class="h-4 w-4" /></a>
                                @if ($canDelete)
                                    <x-admin.delete-button :action="route('admin.quotes.destroy', $quote)" title="删除报价单" :message="'删除报价单 '.$quote->number.' 后，顾客的报价链接也会失效。'" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        </div>
    </div>
</x-layouts.admin>
