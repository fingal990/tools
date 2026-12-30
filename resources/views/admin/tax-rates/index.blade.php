@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\TaxRate::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\TaxRate::class);
    $canBulk = $canDelete;
@endphp
<x-layouts.admin title="税率">
    <div class="w-full space-y-6">
        <x-admin.page-header title="税率" description="商品价格不含税。顾客结账时，按收货地址的国家/地区（和州/省）找到这里的税率加税。">
            <x-slot:actions>
                @can('create', App\Models\TaxRate::class)
                    <a href="{{ route('admin.tax-rates.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新增税率</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.filter-bar placeholder="搜索税种名称、国家或州/省…" />

        <x-admin.table :paginator="$rates" empty="还没有税率" empty-hint="现在所有订单结账时都不加税。需要收税的国家/地区，各添加一个税率。">
            <x-slot:emptyAction>
                @can('create', App\Models\TaxRate::class)
                    <a href="{{ route('admin.tax-rates.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个税率</a>
                @endcan
            </x-slot:emptyAction>
            <x-slot:head>
                <th><x-admin.sort-link column="country" label="国家/地区" :current="$sort" /></th>
                <th>州/省</th>
                <th><x-admin.sort-link column="name" label="税种名称" :current="$sort" /></th>
                <th><x-admin.sort-link column="rate" label="税率" :current="$sort" /></th>
                <th>运费计税</th>
                <th class="w-24 text-right">操作</th>
            </x-slot:head>

            @foreach ($rates as $rate)
                <tr>
                    <td>
                        <div class="font-bold text-slate-800">{{ $countries[$rate->country_code] ?? $rate->country_code }}</div>
                        <div class="font-mono text-[11px] text-slate-400">{{ $rate->country_code }}</div>
                    </td>
                    <td>{!! $rate->state ? e($rate->state) : '<span class="text-slate-400">全国统一</span>' !!}</td>
                    <td class="font-semibold">{{ $rate->name }}</td>
                    <td class="font-mono font-bold text-slate-900">{{ $rate->formattedRate() }}</td>
                    <td>
                        @if ($rate->applies_to_shipping)
                            <x-admin.badge color="success">计税</x-admin.badge>
                        @else
                            <x-admin.badge>不计税</x-admin.badge>
                        @endif
                    </td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <x-admin.edit-link :href="route('admin.tax-rates.edit', $rate)" :editable="$canUpdate" />
                            @if ($canDelete)
                                <x-admin.delete-button :action="route('admin.tax-rates.destroy', $rate)" title="删除税率" :message="'删除「'.$rate->name.'」后，该地区结账时不再加这项税。'" />
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>
</x-layouts.admin>
