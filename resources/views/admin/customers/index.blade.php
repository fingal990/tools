@use('App\Support\Money')
<x-layouts.admin title="客户管理">
    <div class="w-full space-y-6">
        <x-admin.page-header title="客户管理" description="店铺前台的客户账号（自己注册的，或者后台添加的）。累计消费只统计已付款、未取消或退款的订单。">
            <x-slot:actions>
                @can('create', App\Models\User::class)
                    <a href="{{ route('admin.customers.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="user-plus" class="h-4 w-4" /> 添加客户</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.filter-bar placeholder="搜索姓名、邮箱、电话或公司…" :filters="['status', 'verified']">
            <select name="status" class="adm-input w-auto min-w-[150px]" onchange="this.form.submit()" aria-label="账号状态">
                <option value="">全部账号状态</option>
                <option value="active" @selected(request('status') === 'active')>启用中</option>
                <option value="disabled" @selected(request('status') === 'disabled')>已停用</option>
                <option value="invited" @selected(request('status') === 'invited')>邀请待接受</option>
            </select>
            <select name="verified" class="adm-input w-auto min-w-[150px]" onchange="this.form.submit()" aria-label="邮箱验证">
                <option value="">全部邮箱状态</option>
                <option value="yes" @selected(request('verified') === 'yes')>已验证邮箱</option>
                <option value="no" @selected(request('verified') === 'no')>未验证邮箱</option>
            </select>
        </x-admin.filter-bar>

        <x-admin.table :paginator="$customers" empty="还没有客户" empty-hint="顾客在网站注册账号后会出现在这里，也可以在后台添加客户。">
            <x-slot:emptyAction>
                @can('create', App\Models\User::class)
                    <a href="{{ route('admin.customers.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="user-plus" class="h-4 w-4" /> 添加第一个客户</a>
                @endcan
            </x-slot:emptyAction>
            <x-slot:head>
                <th><x-admin.sort-link column="name" label="顾客" :current="$sort" /></th>
                <th>状态</th>
                <th class="text-right"><x-admin.sort-link column="orders" label="订单数" :current="$sort" /></th>
                <th class="text-right"><x-admin.sort-link column="spent" label="累计消费" :current="$sort" /></th>
                <th><x-admin.sort-link column="created" label="注册时间" :current="$sort" /></th>
                <th class="w-16"></th>
            </x-slot:head>

            @foreach ($customers as $customer)
                <tr>
                    <td>
                        <a href="{{ route('admin.customers.show', $customer) }}" class="font-bold text-slate-800 hover:text-sky-700">{{ $customer->name }}</a>
                        <div class="text-[11px] text-slate-400">{{ $customer->email }}{{ $customer->company ? ' · '.$customer->company : '' }}</div>
                    </td>
                    <td>
                        <div class="flex flex-wrap gap-1">
                            @if (! $customer->isActive())
                                <x-admin.badge color="danger">已停用</x-admin.badge>
                            @endif
                            @if ($customer->hasPendingInvitation())
                                <x-admin.badge color="info">邀请待接受</x-admin.badge>
                            @elseif ($customer->email_verified_at)
                                <x-admin.badge color="success">已验证</x-admin.badge>
                            @else
                                <x-admin.badge color="warning">未验证</x-admin.badge>
                            @endif
                        </div>
                    </td>
                    <td class="text-right font-mono">{{ $customer->orders_count }}</td>
                    <td class="text-right font-mono font-bold">{{ $customer->revenue_total ? Money::format((int) $customer->revenue_total) : '—' }}</td>
                    <td class="text-slate-500">{{ $customer->created_at->format('Y-m-d') }}</td>
                    <td class="text-right">
                        <a href="{{ route('admin.customers.show', $customer) }}" class="adm-icon-btn" title="查看详情" aria-label="查看详情"><x-admin.icon name="eye" class="h-4 w-4" /></a>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>
</x-layouts.admin>
