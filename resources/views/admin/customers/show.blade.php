@use('App\Support\Money')
<x-layouts.admin :title="$customer->name">
    <div class="w-full space-y-6">
        <x-admin.page-header :title="$customer->name" :description="$customer->email" :back="route('admin.customers.index')">
            <x-slot:actions>
                @can('sendPasswordReset', $customer)
                <form method="POST" action="{{ route('admin.customers.password-reset', $customer) }}" x-data
                      x-confirm="{ title: '发送重置密码邮件', message: @js($customer->email.' 会收到一个设置新密码的链接。管理员看不到、也不能设置顾客密码。'), confirmText: '发送' }">
                    @csrf
                    <button type="submit" class="adm-btn adm-btn-secondary"><x-admin.icon name="key" class="h-4 w-4" /> 发送重置密码邮件</button>
                </form>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            @foreach ([
                ['已付款订单', $paidOrders, 'cart', 'bg-sky-50 text-sky-600 ring-sky-100'],
                ['累计消费', Money::format($totalSpent), 'money', 'bg-emerald-50 text-emerald-600 ring-emerald-100'],
                ['注册时间', $customer->created_at->format('Y-m-d'), 'clock', 'bg-indigo-50 text-indigo-600 ring-indigo-100'],
                ['邮箱验证', $customer->email_verified_at?->format('Y-m-d') ?? '未验证', 'mail', 'bg-amber-50 text-amber-600 ring-amber-100'],
            ] as [$label, $value, $icon, $tint])
                <div class="adm-card flex items-center justify-between px-5 py-4">
                    <div>
                        <div class="text-[11px] font-bold tracking-wider text-slate-400 uppercase">{{ $label }}</div>
                        <div class="mt-0.5 text-xl font-extrabold text-slate-900">{{ $value }}</div>
                    </div>
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl ring-1 {{ $tint }}"><x-admin.icon :name="$icon" class="h-5 w-5" /></div>
                </div>
            @endforeach
        </div>

        <div class="grid gap-6 xl:grid-cols-3">
            <div class="xl:col-span-2">
                <x-admin.table :paginator="$orders" empty="这位顾客还没有下过单">
                    <x-slot:toolbar>
                        <div class="border-b border-slate-100 px-6 py-4 text-sm font-extrabold text-slate-900">订单记录</div>
                    </x-slot:toolbar>
                    <x-slot:head>
                        <th>订单号</th><th>下单时间</th><th>状态</th><th class="text-right">金额</th>
                    </x-slot:head>
                    @foreach ($orders as $order)
                        <tr>
                            <td>
                                @can('view', $order)
                                    <a href="{{ route('admin.orders.show', $order) }}" class="font-mono font-bold text-sky-700 hover:underline">#{{ $order->number }}</a>
                                @else
                                    <span class="font-mono font-bold">#{{ $order->number }}</span>
                                @endcan
                            </td>
                            <td class="text-slate-500">{{ $order->created_at->format('Y-m-d H:i') }}</td>
                            <td><x-admin.badge :color="$order->status->getColor()">{{ $order->status->getLabel() }}</x-admin.badge></td>
                            <td class="text-right font-mono font-bold">{{ Money::format($order->total) }}</td>
                        </tr>
                    @endforeach
                </x-admin.table>
            </div>

            <x-admin.card title="收货地址簿">
                <div class="space-y-3">
                    @forelse ($addresses as $address)
                        <div class="rounded-xl border border-slate-100 bg-slate-50/60 px-4 py-3 text-[13px] leading-relaxed">
                            @if ($address->is_default)
                                <x-admin.badge color="primary" class="mb-1.5">默认地址</x-admin.badge>
                            @endif
                            @foreach ($address->lines() as $line)
                                <div>{{ $line }}</div>
                            @endforeach
                        </div>
                    @empty
                        <p class="text-xs text-slate-400">暂无保存的收货地址。</p>
                    @endforelse
                </div>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
