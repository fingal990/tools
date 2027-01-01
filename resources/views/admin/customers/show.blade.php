@use('App\Support\Money')
<x-layouts.admin :title="$customer->name">
    <div class="w-full space-y-6">
        <x-admin.page-header :title="$customer->name" :description="$customer->email" :back="route('admin.customers.index')">
            <x-slot:actions>
                @can('update', $customer)
                    @if ($customer->hasPendingInvitation() && $customer->isActive())
                        <form method="POST" action="{{ route('admin.customers.invite', $customer) }}" x-data
                              x-confirm="{ title: '重新发送邀请', message: @js($customer->email.' 会收到新的设置密码链接（7 天有效），旧链接失效。'), confirmText: '发送' }">
                            @csrf
                            <button type="submit" class="adm-btn adm-btn-secondary"><x-admin.icon name="mail" class="h-4 w-4" /> 重新发送邀请</button>
                        </form>
                    @endif
                    <a href="{{ route('admin.customers.edit', $customer) }}" class="adm-btn adm-btn-primary"><x-admin.icon name="pencil" class="h-4 w-4" /> 编辑</a>
                @endcan
                @can('sendPasswordReset', $customer)
                <form method="POST" action="{{ route('admin.customers.password-reset', $customer) }}" x-data
                      x-confirm="{ title: '发送重置密码邮件', message: @js($customer->email.' 会收到一个设置新密码的链接。管理员看不到、也不能设置顾客密码。'), confirmText: '发送' }">
                    @csrf
                    <button type="submit" class="adm-btn adm-btn-secondary"><x-admin.icon name="key" class="h-4 w-4" /> 发送重置密码邮件</button>
                </form>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        @if (! $customer->isActive())
            <div role="status" class="flex items-center gap-3 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3 text-[13px] text-rose-800">
                <x-admin.icon name="lock" class="h-4 w-4 shrink-0" />
                <span><strong>账号已停用：</strong>这位客户不能登录前台。需要恢复时点「编辑」打开「启用账号」。</span>
            </div>
        @elseif ($customer->hasPendingInvitation())
            <div role="status" class="flex items-center gap-3 rounded-2xl border border-sky-200 bg-sky-50 px-5 py-3 text-[13px] text-sky-800">
                <x-admin.icon name="mail" class="h-4 w-4 shrink-0" />
                <span><strong>邀请待接受：</strong>{{ $customer->invited_at->format('Y-m-d H:i') }} 发送了邀请邮件，客户还没有设置密码。链接 7 天有效，过期后可以重新发送。</span>
            </div>
        @endif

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
            <div class="min-w-0 space-y-6 xl:col-span-2">
                @if ($timeline->types() !== [])
                    @include('admin.customers.partials.timeline', [
                        'description' => '这个账号的记录，加上用同一个邮箱（不分大小写）提交的'.$timeline->nouns().'，最新的在前。',
                    ])
                @endif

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

            <div class="space-y-6">
            <x-admin.card title="客户资料">
                <dl class="space-y-3 text-[13px]">
                    @foreach ([
                        '电话' => $customer->phone,
                        '公司' => $customer->company,
                        '国家 / 地区' => $customer->countryName(),
                        '账号状态' => $customer->isActive() ? '启用中' : '已停用',
                    ] as $label => $value)
                        <div class="flex justify-between gap-4">
                            <dt class="shrink-0 text-slate-400">{{ $label }}</dt>
                            <dd class="min-w-0 text-right font-semibold break-words text-slate-800">{{ $value ?: '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
                <div class="mt-4 rounded-xl border border-amber-100 bg-amber-50/60 px-4 py-3">
                    <p class="text-[11px] font-bold text-amber-700">内部备注（只有后台能看到）</p>
                    <p class="mt-1 text-[13px] whitespace-pre-line text-slate-700">{{ $customer->admin_note ?: '—' }}</p>
                </div>
            </x-admin.card>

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
    </div>
</x-layouts.admin>
