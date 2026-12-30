@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\Coupon::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\Coupon::class);
    $canBulk = $canDelete;
@endphp
<x-layouts.admin title="优惠券与促销">
    <div class="w-full space-y-6">
        <x-admin.page-header title="优惠券与促销" description="优惠码由顾客在结算页输入；自动满减无需输入，达到条件自动生效。">
            <x-slot:actions>
                @can('create', App\Models\Coupon::class)
                    <a href="{{ route('admin.coupons.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新建优惠活动</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.filter-bar placeholder="搜索活动名称或优惠码…" />

        <x-admin.table :paginator="$coupons" empty="还没有优惠活动" empty-hint="可以建一个优惠码让顾客在结算页输入，也可以建不用输入、达到条件就自动生效的优惠。">
            <x-slot:emptyAction>
                @can('create', App\Models\Coupon::class)
                    <a href="{{ route('admin.coupons.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个优惠活动</a>
                @endcan
            </x-slot:emptyAction>
            <x-slot:head>
                <th><x-admin.sort-link column="name" label="活动名称" :current="$sort" /></th>
                <th>优惠码</th>
                <th>优惠内容</th>
                <th class="text-right"><x-admin.sort-link column="used" label="已使用" :current="$sort" /></th>
                <th><x-admin.sort-link column="ends" label="结束时间" :current="$sort" /></th>
                <th>状态</th>
                <th class="w-24 text-right">操作</th>
            </x-slot:head>

            @foreach ($coupons as $coupon)
                <tr>
                    <td class="font-bold text-slate-800"><a href="{{ route('admin.coupons.edit', $coupon) }}" class="hover:text-sky-700">{{ $coupon->name }}</a></td>
                    <td>
                        @if ($coupon->code)
                            <span class="rounded-md bg-slate-900 px-2 py-0.5 font-mono text-[11px] font-bold text-white">{{ $coupon->code }}</span>
                        @else
                            <x-admin.badge color="info">自动满减</x-admin.badge>
                        @endif
                    </td>
                    <td>
                        {{ $coupon->summary() }}
                        @if ($coupon->min_subtotal)
                            <div class="text-[11px] text-slate-400">满 {{ App\Support\Money::format($coupon->min_subtotal) }}</div>
                        @endif
                    </td>
                    <td class="text-right font-mono">{{ $coupon->times_used }}{{ $coupon->usage_limit ? ' / '.$coupon->usage_limit : '' }}</td>
                    <td class="text-slate-500">{{ $coupon->ends_at?->format('Y-m-d H:i') ?? '永久有效' }}</td>
                    <td>
                        @if ($coupon->isRunning())
                            <x-admin.badge color="success">进行中</x-admin.badge>
                        @elseif (! $coupon->is_active)
                            <x-admin.badge>已停用</x-admin.badge>
                        @elseif ($coupon->starts_at?->isFuture())
                            <x-admin.badge color="warning">未开始</x-admin.badge>
                        @else
                            <x-admin.badge>已结束</x-admin.badge>
                        @endif
                    </td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <x-admin.edit-link :href="route('admin.coupons.edit', $coupon)" :editable="$canUpdate" />
                            @if ($canDelete)
                                <x-admin.delete-button :action="route('admin.coupons.destroy', $coupon)" title="删除优惠活动" :message="'删除「'.$coupon->name.'」。已下单的订单不受影响。'" />
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>
</x-layouts.admin>
