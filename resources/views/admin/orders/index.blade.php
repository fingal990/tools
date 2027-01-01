@php
    $canCreate = auth('admin')->user()->can('create', App\Models\Order::class);
@endphp
<x-layouts.admin title="订单管理">
    <div class="w-full space-y-6">
        <x-admin.page-header title="订单管理"
                             :description="'顾客在网站结账后生成订单，先是「待付款」，过了付款截止还没付款会自动取消（收到过钱的不会）。'
                                 .($canCreate ? '和客户谈好价格的订单点「新建订单」在后台开，' : '后台开的订单在「来源」一列标着「后台开单」，')
                                 .'设了订金的是「待付订金」，收到订金后是「生产中」，全部付清变成「已付款」后才能发货。点订单号打开订单，登记收款、发货、取消或记录退款。'">
            <x-slot:actions>
                @if ($canCreate)
                    <a href="{{ route('admin.orders.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新建订单</a>
                @endif
                @can('export', App\Models\Order::class)
                    <a href="{{ route('admin.orders.export', request()->except('page')) }}" class="adm-btn adm-btn-secondary" title="按当前筛选导出">
                        <x-admin.icon name="download" class="h-4 w-4 text-slate-400" /> 导出 CSV
                    </a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.tabs :tabs="$tabs" param="tab" />

        <x-admin.filter-bar placeholder="搜索订单号或邮箱…" :keep="['tab']" :filters="['status']">
            <x-admin.combobox name="status" :options="App\Http\Controllers\Admin\OrderController::statusOptions()" :value="request('status', [])" multiple placeholder="全部状态" wrapper-class="min-w-[200px]" />
        </x-admin.filter-bar>

        <x-admin.table :paginator="$orders" empty="还没有订单"
                       :empty-hint="'顾客在网站结账后，订单会出现在这里。'.($canCreate ? '和客户谈好价格的订单，点右上角「新建订单」在后台开。' : '')">
            <x-slot:head>
                <th><x-admin.sort-link column="created" label="订单号 / 时间" :current="$sort" /></th>
                <th>顾客邮箱</th>
                <th>收货国家</th>
                <th>状态</th>
                <th>来源</th>
                <th>支付方式</th>
                @if ($showDeadline)
                    <th>付款截止</th>
                @endif
                <th class="text-right"><x-admin.sort-link column="total" label="金额" :current="$sort" /></th>
                <th class="w-16"></th>
            </x-slot:head>

            @foreach ($orders as $order)
                @php
                    $country = $order->shipping_address['country_code'] ?? null;
                    // 待付款订单的付款截止：24 小时内到期标黄，已过期标红（等定时任务自动取消）
                    $deadline = $order->status === App\Enums\OrderStatus::Pending ? $order->expires_at : null;
                    $deadlineState = match (true) {
                        $deadline === null => 'none',
                        $deadline->isPast() => 'overdue',
                        $deadline->lte(now()->addDay()) => 'soon',
                        default => 'later',
                    };
                @endphp
                <tr>
                    <td>
                        <a href="{{ route('admin.orders.show', $order) }}" class="font-mono font-bold text-sky-700 hover:underline">#{{ $order->number }}</a>
                        <div class="text-[11px] text-slate-400">{{ $order->created_at->format('Y-m-d H:i') }}</div>
                    </td>
                    <td class="max-w-[220px] truncate">{{ $order->email }}</td>
                    <td>{{ $country ? ($countries[$country] ?? $country) : '—' }}</td>
                    <td><x-admin.badge :color="$order->status->getColor()">{{ $order->statusLabel() }}</x-admin.badge></td>
                    <td class="whitespace-nowrap text-slate-500" data-source="{{ $order->source }}">{{ $order->sourceLabel() }}</td>
                    <td class="text-slate-500">{{ $order->payment_method ? App\Services\OrderService::gatewayName($order->payment_method) : '—' }}</td>
                    @if ($showDeadline)
                        <td data-deadline="{{ $deadlineState }}" data-order="{{ $order->id }}" @if ($deadline) title="{{ $deadline->diffForHumans() }}" @endif
                            @class([
                                'whitespace-nowrap',
                                'text-slate-300' => $deadlineState === 'none',
                                'text-slate-500' => $deadlineState === 'later',
                                'text-amber-700' => $deadlineState === 'soon',
                                'text-rose-600' => $deadlineState === 'overdue',
                            ])>
                            @if ($deadline)
                                <span class="font-mono text-[12px]">{{ $deadline->format('Y-m-d H:i') }}</span>
                                @if ($deadlineState === 'soon')
                                    <div class="text-[11px] font-bold">{{ $deadline->diffForHumans() }}到期</div>
                                @elseif ($deadlineState === 'overdue')
                                    <div class="text-[11px] font-bold">已过期</div>
                                @endif
                            @else
                                —
                            @endif
                        </td>
                    @endif
                    <td class="text-right font-mono font-bold text-slate-900">
                        {{ App\Support\Money::format($order->total) }}
                        @if ($order->amount_paid > 0 && $order->amount_paid < $order->total)
                            <div class="text-[11px] font-semibold text-slate-400">已收 {{ App\Support\Money::format($order->amount_paid) }}</div>
                        @endif
                    </td>
                    <td class="text-right">
                        <a href="{{ route('admin.orders.show', $order) }}" class="adm-icon-btn" title="查看订单" aria-label="查看订单"><x-admin.icon name="eye" class="h-4 w-4" /></a>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>
</x-layouts.admin>
