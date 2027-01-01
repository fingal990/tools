@php
    $listAdmin = auth('admin')->user();
    $canDelete = $listAdmin->can('deleteAny', App\Models\Quote::class);
    $tabs = ['all' => ['全部', $counts['all']]];
    foreach (App\Enums\QuoteStatus::cases() as $status) {
        $tabs[$status->value] = [$status->shortLabel(), $counts[$status->value]];
    }
@endphp
<x-layouts.admin title="报价单">
    <div class="w-full space-y-6">
        <x-admin.page-header title="报价单" description="顾客用前台「在线报价」生成的报价单。提交询盘后状态变成「新询盘」，同时发邮件到线索通知邮箱；跟进后改成已联系、已成交或已关闭。">
            <x-slot:actions>
                @can('export', App\Models\Quote::class)
                    <a href="{{ route('admin.quotes.export', request()->only(['status', 'q', 'sort', 'dir'])) }}" class="adm-btn adm-btn-secondary"><x-admin.icon name="download" class="h-4 w-4" /> 导出 CSV</a>
                @endcan
                <a href="{{ route('quote.create') }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 前台报价器</a>
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.tabs param="status" :tabs="$tabs" />

        <x-admin.filter-bar placeholder="搜索报价单号、姓名、邮箱、公司或电话…" :keep="['status']" />

        <div x-data="adminBulk(@js($quotes->pluck('id')))">
            <x-admin.table :paginator="$quotes" empty="还没有报价单" empty-hint="顾客在前台在线报价页生成报价单后会出现在这里。">
                <x-slot:toolbar>
                    @if ($canDelete)
                        <x-admin.bulk-bar :delete="route('admin.quotes.bulk-destroy')" label="张报价单" />
                    @endif
                </x-slot:toolbar>
                <x-slot:head>
                    @if ($canDelete)
                        <th class="w-10"><input type="checkbox" @change="toggleAll()" :checked="allSelected" aria-label="全选"></th>
                    @endif
                    <th>报价单</th>
                    <th>顾客</th>
                    <th>屏幕</th>
                    <th class="text-right"><x-admin.sort-link column="total" label="合计" :current="$sort" /></th>
                    <th>状态</th>
                    <th><x-admin.sort-link column="created" label="生成时间" :current="$sort" /></th>
                    <th class="w-24 text-right">操作</th>
                </x-slot:head>
                @foreach ($quotes as $quote)
                    @php($s = $quote->summary)
                    <tr @class(['bg-amber-50/40' => $quote->status === App\Enums\QuoteStatus::Submitted])>
                        @if ($canDelete)
                            <td><input type="checkbox" x-model.number="selected" value="{{ $quote->id }}" aria-label="选择报价单 {{ $quote->number }}"></td>
                        @endif
                        <td><a href="{{ route('admin.quotes.show', $quote) }}" class="font-mono font-bold text-slate-800 hover:text-sky-700">{{ $quote->number }}</a></td>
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
