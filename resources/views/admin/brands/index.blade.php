@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\Brand::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\Brand::class);
    $canBulk = $canDelete;
@endphp
<x-layouts.admin title="品牌管理">
    <div class="w-full space-y-6">
        <x-admin.page-header title="品牌管理" description="在商品资料里给商品选品牌后，品牌名称显示在前台商品页的商品名称上方。">
            <x-slot:actions>
                @can('create', App\Models\Brand::class)
                    <a href="{{ route('admin.brands.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新增品牌</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.filter-bar placeholder="搜索品牌名称…" :filters="['active']">
            <select name="active" class="adm-input w-auto min-w-[140px]" onchange="this.form.submit()" aria-label="前台显示">
                <option value="">全部状态</option>
                <option value="yes" @selected(request('active') === 'yes')>前台显示</option>
                <option value="no" @selected(request('active') === 'no')>已隐藏</option>
            </select>
        </x-admin.filter-bar>

        <div x-data="adminBulk(@js($brands->pluck('id')))">
            <x-admin.table :paginator="$brands" empty="还没有品牌" empty-hint="商品可以不选品牌。需要显示品牌时，先在这里添加。">
                <x-slot:emptyAction>
                    @can('create', App\Models\Brand::class)
                        <a href="{{ route('admin.brands.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个品牌</a>
                    @endcan
                </x-slot:emptyAction>
                <x-slot:toolbar>
                    @if ($canBulk)
                    <x-admin.bulk-bar :delete="$canDelete ? route('admin.brands.bulk-destroy') : null" label="个品牌" confirm="原来属于这些品牌的商品不受影响。" />
                    @endif
                </x-slot:toolbar>
                <x-slot:head>
                    @if ($canBulk)
                        <th class="w-10"><input type="checkbox" @change="toggleAll()" :checked="allSelected" aria-label="全选"></th>
                    @endif
                    <th><x-admin.sort-link column="name" label="品牌" :current="$sort" /></th>
                    <th>URL 别名</th>
                    <th class="text-right"><x-admin.sort-link column="products" label="商品数" :current="$sort" /></th>
                    <th>前台显示</th>
                    <th class="w-24 text-right">操作</th>
                </x-slot:head>
                @foreach ($brands as $brand)
                    <tr>
                        @if ($canBulk)
                            <td><input type="checkbox" x-model.number="selected" value="{{ $brand->id }}" aria-label="选择 {{ $brand->name }}"></td>
                        @endif
                        <td>
                            <a href="{{ route('admin.brands.edit', $brand) }}" class="flex items-center gap-3">
                                <span class="adm-checker flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg ring-1 ring-slate-200">
                                    @if ($brand->logo)
                                        <img src="{{ Storage::disk('public')->url($brand->logo) }}" alt="" class="h-full w-full object-contain" loading="lazy">
                                    @else
                                        <x-admin.icon name="tag" class="h-4 w-4 text-slate-300" />
                                    @endif
                                </span>
                                <span>
                                    <span class="block font-bold text-slate-800 hover:text-sky-700">{{ $brand->name_zh ?: $brand->name }}</span>
                                    @if ($brand->name_zh)
                                        <span class="block text-[11px] text-slate-400">{{ $brand->name }}</span>
                                    @endif
                                </span>
                            </a>
                        </td>
                        <td class="font-mono text-xs text-slate-500">{{ $brand->slug }}</td>
                        <td class="text-right font-mono">{{ $brand->products_count }}</td>
                        <td><x-admin.toggle :url="route('admin.brands.toggle', $brand)" field="is_active" :checked="$brand->is_active" :label="'在前台显示 '.$brand->name" :disabled="! $canUpdate" /></td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                <x-admin.edit-link :href="route('admin.brands.edit', $brand)" :editable="$canUpdate" />
                                @if ($canDelete)
                                    <x-admin.delete-button :action="route('admin.brands.destroy', $brand)" title="删除品牌" :message="'删除「'.$brand->name.'」。原来属于它的商品不受影响。'" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        </div>
    </div>
</x-layouts.admin>
