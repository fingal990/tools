@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\ShippingZone::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\ShippingZone::class);
    $canBulk = $canDelete;
@endphp
<x-layouts.admin title="运费区域">
    <div class="w-full space-y-6">
        <x-admin.page-header title="运费区域" description="按收货国家分区域设置配送方式和运费。同一国家出现在多个区域时，用「匹配优先级」数字更小的区域。">
            <x-slot:actions>
                @can('create', App\Models\ShippingZone::class)
                    <a href="{{ route('admin.shipping-zones.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新增运费区域</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.filter-bar placeholder="搜索区域名称…" />

        <x-admin.table :paginator="$zones" empty="还没有运费区域" empty-hint="没有运费区域时，顾客无法结算。先添加一个区域，并在里面启用至少一种配送方式。">
            <x-slot:emptyAction>
                @can('create', App\Models\ShippingZone::class)
                    <a href="{{ route('admin.shipping-zones.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个运费区域</a>
                @endcan
            </x-slot:emptyAction>
            <x-slot:head>
                <th><x-admin.sort-link column="name" label="区域名称" :current="$sort" /></th>
                <th>包含国家/地区</th>
                <th class="text-right">配送方式</th>
                <th class="text-right"><x-admin.sort-link column="sort" label="匹配优先级" :current="$sort" /></th>
                <th class="w-24 text-right">操作</th>
            </x-slot:head>

            @foreach ($zones as $zone)
                @php($names = collect($zone->countries ?? [])->map(fn ($code) => $countries[$code] ?? $code))
                <tr>
                    <td class="font-bold text-slate-800">
                        <a href="{{ route('admin.shipping-zones.edit', $zone) }}" class="hover:text-sky-700">{{ $zone->name }}</a>
                    </td>
                    <td class="max-w-md">
                        @if ($zone->is_rest_of_world)
                            <x-admin.badge color="info">其他所有国家/地区</x-admin.badge>
                        @else
                            <span class="text-slate-600">{{ $names->take(4)->implode('、') }}</span>
                            @if ($names->count() > 4)
                                <span class="text-slate-400">等 {{ $names->count() }} 个</span>
                            @endif
                        @endif
                    </td>
                    <td class="text-right font-mono">{{ $zone->methods_count }}</td>
                    <td class="text-right font-mono">{{ $zone->sort_order }}</td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <x-admin.edit-link :href="route('admin.shipping-zones.edit', $zone)" :editable="$canUpdate" />
                            @if ($canDelete)
                                <x-admin.delete-button :action="route('admin.shipping-zones.destroy', $zone)" title="删除运费区域" :message="'删除「'.$zone->name.'」和它的全部配送方式。这些国家的顾客将无法结算，除非有其他区域覆盖。'" />
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>
</x-layouts.admin>
