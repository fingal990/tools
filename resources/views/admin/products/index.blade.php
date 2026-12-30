@use('App\Support\Money')
@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\Product::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\Product::class);
    $canCreate = $listAdmin->can('create', App\Models\Product::class);
    $canBulk = $canDelete || $canUpdate;
@endphp
<x-layouts.admin title="商品管理">
    <div class="w-full space-y-6">
        <x-admin.page-header title="商品管理" description="新建商品按步骤填写（类型与分类 → 图片与描述 → 参数 → 价格与库存 → 报价配套 → 上架），已有商品在全屏编辑页里修改全部资料。">
            <x-slot:actions>
                @include('admin.products.partials.csv-menu')
                @can('create', App\Models\Product::class)
                    <a href="{{ route('admin.products.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加新商品</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            @foreach ([
                ['商品总数', $stats['total'], 'bag', 'bg-sky-50 text-sky-600 ring-sky-100'],
                ['在售中', $stats['active'], 'check-circle', 'bg-emerald-50 text-emerald-600 ring-emerald-100'],
                ['库存总件数', number_format($stats['units']), 'layers', 'bg-indigo-50 text-indigo-600 ring-indigo-100'],
                ['低库存（≤ '.$threshold.'）', $stats['low'], 'warn', 'bg-amber-50 text-amber-600 ring-amber-100'],
            ] as [$label, $value, $icon, $tint])
                <div class="adm-card flex items-center justify-between px-5 py-4">
                    <div>
                        <div class="text-[11px] font-bold tracking-wider text-slate-400 uppercase">{{ $label }}</div>
                        <div class="mt-0.5 text-2xl font-extrabold text-slate-900">{{ $value }}</div>
                    </div>
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl ring-1 {{ $tint }}"><x-admin.icon :name="$icon" class="h-5 w-5" /></div>
                </div>
            @endforeach
        </div>

        <x-admin.tabs :tabs="$tabs" param="tab" />

        <x-admin.filter-bar placeholder="搜索商品名称或 SKU…" :keep="['tab']" :filters="['brand', 'category']">
            <select name="category" class="adm-input w-auto min-w-[160px]" onchange="this.form.submit()" aria-label="分类">
                <option value="">全部分类</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(request('category') === (string) $category->id)>{{ $category->name_zh ?: $category->name }}</option>
                @endforeach
            </select>
            <select name="brand" class="adm-input w-auto min-w-[140px]" onchange="this.form.submit()" aria-label="品牌">
                <option value="">全部品牌</option>
                @foreach ($brands as $id => $name)
                    <option value="{{ $id }}" @selected(request('brand') === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </x-admin.filter-bar>

        <div x-data="adminBulk(@js($products->pluck('id')))">
            <x-admin.table :paginator="$products" empty="没有符合条件的商品">
                <x-slot:toolbar>
                    @if ($canBulk)
                    <x-admin.bulk-bar :delete="$canDelete ? route('admin.products.bulk-destroy') : null" label="个商品" confirm="已下单的订单不受影响。">
                        @if ($canUpdate)
                            <button type="button" @click="$dispatch('open-modal', 'bulk-edit')" class="adm-btn adm-btn-secondary adm-btn-sm"><x-admin.icon name="pencil" class="h-3.5 w-3.5" /> 批量设置</button>
                        @endif
                    </x-admin.bulk-bar>
                    @endif
                </x-slot:toolbar>
                <x-slot:head>
                    @if ($canBulk)
                        <th class="w-10"><input type="checkbox" @change="toggleAll()" :checked="allSelected" aria-label="全选"></th>
                    @endif
                    <th><x-admin.sort-link column="name" label="商品" :current="$sort" /></th>
                    <th class="text-right"><x-admin.sort-link column="price" label="价格" :current="$sort" /></th>
                    <th class="text-right"><x-admin.sort-link column="stock" label="库存" :current="$sort" /></th>
                    <th>上架</th>
                    <th>精选</th>
                    <th><x-admin.sort-link column="updated" label="更新时间" :current="$sort" /></th>
                    <th class="w-24 text-right">操作</th>
                </x-slot:head>
                @foreach ($products as $product)
                    @php
                        $stock = $product->stock();
                        $stockTone = $stock <= 0 ? 'danger' : ($stock <= $threshold ? 'warning' : 'success');
                    @endphp
                    <tr>
                        @if ($canBulk)
                            <td><input type="checkbox" x-model.number="selected" value="{{ $product->id }}" aria-label="选择 {{ $product->name }}"></td>
                        @endif
                        <td>
                            <a href="{{ route('admin.products.edit', $product) }}" class="flex items-center gap-3">
                                <span class="adm-checker flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-lg ring-1 ring-slate-200">
                                    @if ($product->imageUrl())
                                        <img src="{{ $product->imageUrl() }}" alt="" class="h-full w-full object-cover" loading="lazy">
                                    @else
                                        <x-admin.icon name="photo" class="h-5 w-5 text-slate-300" />
                                    @endif
                                </span>
                                <span class="min-w-0">
                                    <span class="block max-w-[340px] truncate font-bold text-slate-800 hover:text-sky-700">{{ $product->name_zh ?: $product->name }}</span>
                                    @if ($product->setup_step !== null)
                                        <span class="mt-0.5 inline-block rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 ring-1 ring-amber-100">未完成 · 第 {{ $product->setup_step }} 步</span>
                                    @endif
                                    <span class="block max-w-[340px] truncate text-[11px] text-slate-400">
                                        {{ $product->name_zh ? $product->name : '' }}{{ $product->sku ? ' · '.$product->sku : '' }}{{ $product->brand ? ' · '.$product->brand->name : '' }}
                                    </span>
                                </span>
                            </a>
                        </td>
                        <td class="text-right">
                            <span class="font-mono font-bold text-slate-900">{{ Money::format($product->currentPrice()) }}</span>
                            @if ($product->isOnSale() && $product->wasPrice())
                                <span class="block font-mono text-[11px] text-slate-400 line-through">{{ Money::format($product->wasPrice()) }}</span>
                            @endif
                        </td>
                        <td class="text-right">
                            @if ($product->tracksStock())
                                <x-admin.badge :color="$stockTone" class="font-mono">{{ $stock }}</x-admin.badge>
                            @else
                                <x-admin.badge color="info">按订单生产</x-admin.badge>
                            @endif
                            @if ($product->variants->isNotEmpty())
                                <span class="block text-[10px] text-slate-400">{{ $product->variants->count() }} 个规格</span>
                            @endif
                        </td>
                        <td><x-admin.toggle :url="route('admin.products.toggle', $product)" field="is_active" :checked="$product->is_active" :label="'上架 '.$product->name" :disabled="! $canUpdate" /></td>
                        <td><x-admin.toggle :url="route('admin.products.toggle', $product)" field="is_featured" :checked="$product->is_featured" :label="'首页精选 '.$product->name" :disabled="! $canUpdate" /></td>
                        <td class="text-slate-500">{{ $product->updated_at?->format('Y-m-d H:i') }}</td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                @if ($product->setup_step !== null && $canUpdate)
                                    <a href="{{ route('admin.products.setup', [$product, $product->setup_step]) }}" class="adm-btn adm-btn-secondary adm-btn-sm" title="继续新建向导">继续填写</a>
                                @endif
                                <x-admin.edit-link :href="route('admin.products.edit', $product)" :editable="$canUpdate" />
                                @if ($canCreate)
                                    <form method="POST" action="{{ route('admin.products.duplicate', $product) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="adm-icon-btn" title="复制商品" aria-label="复制 {{ $product->name }}"><x-admin.icon name="copy" class="h-4 w-4" /></button>
                                    </form>
                                @endif
                                @if ($canDelete)
                                    <x-admin.delete-button :action="route('admin.products.destroy', $product)" title="删除商品" :message="'删除「'.$product->name.'」。已下单的订单不受影响。'" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>

            @if ($canUpdate)
                @include('admin.products.partials.bulk-edit')
            @endif
        </div>
    </div>
</x-layouts.admin>
