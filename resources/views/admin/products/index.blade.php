@use('App\Support\Money')
@use('App\Services\Catalog\ProductDuplicator')
@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\Product::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\Product::class);
    $canCreate = $listAdmin->can('create', App\Models\Product::class);
    $canBulk = $canDelete || $canUpdate;
    // 搜索词在 SKU 里出现时高亮
    $highlight = function (string $text) use ($search): string {
        $position = $search === '' ? false : mb_stripos($text, $search);

        if ($position === false) {
            return e($text);
        }

        $length = mb_strlen($search);

        return e(mb_substr($text, 0, $position))
            .'<mark class="rounded bg-amber-200/80 px-0.5 text-slate-900">'.e(mb_substr($text, $position, $length)).'</mark>'
            .e(mb_substr($text, $position + $length));
    };
@endphp
<x-layouts.admin title="商品管理">
    <div class="w-full space-y-6">
        <x-admin.page-header title="商品管理" description="点商品名称修改资料；「在售」开关关掉后，顾客在前台就看不到这个商品。">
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

        <x-admin.filter-bar placeholder="搜索 SKU 或商品名称…" :keep="['tab']" :filters="['brand', 'category']">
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
            <x-admin.table :paginator="$products" empty="还没有商品" :empty-hint="$canCreate ? '按步骤填写分类、图片、参数和价格，最后一步选择「上架」后，顾客就能在前台看到。' : null" compact>
                <x-slot:emptyAction>
                    @if ($canCreate)
                        <a href="{{ route('admin.products.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个商品</a>
                    @endif
                </x-slot:emptyAction>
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
                    <th>
                        <span class="inline-flex items-center gap-1.5">
                            <x-admin.sort-link column="name" label="商品" :current="$sort" />
                            <span class="text-slate-300">/</span>
                            {{-- 虚线下划线：鼠标停留看说明（title） --}}
                            <span title="SKU：商品编号，每个商品都不一样"><x-admin.sort-link column="sku" label="SKU" :current="$sort" class="underline decoration-slate-300 decoration-dotted underline-offset-4" /></span>
                        </span>
                    </th>
                    <th class="text-right"><x-admin.sort-link column="price" label="价格" :current="$sort" /></th>
                    <th class="text-right"><x-admin.sort-link column="stock" label="库存" :current="$sort" /></th>
                    <th title="在售：打开后顾客在前台能看到这个商品；精选：首页精选推荐"><span class="cursor-help underline decoration-slate-300 decoration-dotted underline-offset-4">在售 / 精选</span></th>
                    <th><x-admin.sort-link column="updated" label="更新时间" :current="$sort" /></th>
                    <th class="w-24 text-right">操作</th>
                </x-slot:head>
                @foreach ($products as $product)
                    @php
                        $stock = $product->stock();
                        $stockTone = $stock <= 0 ? 'danger' : ($stock <= $threshold ? 'warning' : 'success');
                    @endphp
                    <tr class="group">
                        @if ($canBulk)
                            <td><input type="checkbox" x-model.number="selected" value="{{ $product->id }}" aria-label="选择 {{ $product->name }}"></td>
                        @endif
                        <td>
                            @php($editUrl = route('admin.products.edit', $product))
                            <div class="flex items-center gap-3">
                                <a href="{{ $editUrl }}" tabindex="-1" aria-hidden="true" class="adm-checker flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-lg ring-1 ring-slate-200">
                                    @if ($product->imageUrl())
                                        <img src="{{ $product->imageUrl() }}" alt="" class="h-full w-full object-cover" loading="lazy">
                                    @else
                                        <x-admin.icon name="photo" class="h-5 w-5 text-slate-300" />
                                    @endif
                                </a>
                                <div class="w-[380px] min-w-0 space-y-1">
                                    {{-- 第 1 行：名称；向导没走完的商品带步骤标记 --}}
                                    <div class="flex min-w-0 items-center gap-2">
                                        <a href="{{ $editUrl }}" class="truncate font-bold text-slate-800 hover:text-sky-700" title="{{ $product->name_zh ?: $product->name }}">{{ $product->name_zh ?: $product->name }}</a>
                                        @if ($product->setup_step !== null)
                                            <span class="shrink-0 rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 ring-1 ring-amber-100">未完成 · 第 {{ $product->setup_step }} 步</span>
                                        @endif
                                    </div>
                                    {{-- 第 2 行：SKU（悬停出现复制按钮）和英文名 --}}
                                    <div class="flex h-5 min-w-0 items-center gap-1 text-[11px]">
                                        @if ($product->missingSku())
                                            <a href="{{ $editUrl }}" class="inline-flex shrink-0 items-center gap-1 rounded-md bg-rose-50 px-1.5 py-0.5 font-bold text-rose-700 ring-1 ring-rose-200 transition hover:bg-rose-100" title="SKU 是必填项，点击去填写">
                                                <x-admin.icon name="warn" class="h-3 w-3" /> 缺少 SKU
                                            </a>
                                        @else
                                            <span class="max-w-[220px] shrink-0 truncate rounded-md bg-slate-100 px-1.5 py-0.5 font-mono font-bold tracking-tight text-slate-700 ring-1 ring-slate-200/80" title="SKU：{{ $product->sku }}">{!! $highlight((string) $product->sku) !!}</span>
                                            <button type="button" x-data @click="$copy(@js($product->sku), '已复制 SKU')"
                                                    class="adm-icon-btn h-5 w-5 shrink-0 rounded-md opacity-0 transition group-hover:opacity-100 focus-visible:opacity-100" title="复制 SKU" aria-label="复制 SKU {{ $product->sku }}">
                                                <x-admin.icon name="copy" class="h-3 w-3" />
                                            </button>
                                        @endif
                                        @if ($product->name_zh)
                                            <span class="ml-1 truncate text-slate-400" title="{{ $product->name }}">{{ $product->name }}</span>
                                        @endif
                                    </div>
                                    {{-- 第 3 行：分类、参数模板、品牌 --}}
                                    @php($shownCategories = $product->categories->take(2))
                                    @if ($shownCategories->isNotEmpty() || $product->specTemplate || $product->brand)
                                        <div class="flex min-w-0 flex-wrap items-center gap-1 text-[10px] font-semibold">
                                            @foreach ($shownCategories as $category)
                                                <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-slate-600">{{ $category->name_zh ?: $category->name }}</span>
                                            @endforeach
                                            @if ($product->categories->count() > 2)
                                                <span class="text-slate-400" title="{{ $product->categories->skip(2)->map(fn ($c) => $c->name_zh ?: $c->name)->implode('、') }}">+{{ $product->categories->count() - 2 }}</span>
                                            @endif
                                            @if ($product->specTemplate)
                                                <span class="inline-flex items-center gap-0.5 rounded-md bg-indigo-50 px-1.5 py-0.5 text-indigo-600"><x-admin.icon name="adjustments" class="h-3 w-3" /> {{ $product->specTemplate->name }}</span>
                                            @endif
                                            @if ($product->brand)
                                                <span class="text-slate-400">{{ $product->brand->name }}</span>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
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
                        <td>
                            <div class="space-y-1.5 text-[11px] whitespace-nowrap text-slate-500">
                                <div class="flex items-center gap-2"><x-admin.toggle :url="route('admin.products.toggle', $product)" field="is_active" :checked="$product->is_active" :label="'在售：'.$product->name" :disabled="! $canUpdate" /> 在售</div>
                                <div class="flex items-center gap-2"><x-admin.toggle :url="route('admin.products.toggle', $product)" field="is_featured" :checked="$product->is_featured" :label="'首页精选：'.$product->name" :disabled="! $canUpdate" /> 精选</div>
                            </div>
                        </td>
                        <td class="whitespace-nowrap text-slate-500" title="{{ $product->updated_at?->format('Y-m-d H:i:s') }}">
                            <span class="block">{{ $product->updated_at?->format('Y-m-d') }}</span>
                            <span class="block text-[11px] text-slate-400">{{ $product->updated_at?->format('H:i') }}</span>
                        </td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                @if ($product->setup_step !== null && $canUpdate)
                                    <a href="{{ route('admin.products.setup', [$product, $product->setup_step]) }}" class="adm-icon-btn text-amber-600" title="继续填写（新建向导第 {{ $product->setup_step }} 步）" aria-label="继续填写"><x-admin.icon name="arrow-right" class="h-4 w-4" /></a>
                                @endif
                                <x-admin.edit-link :href="route('admin.products.edit', $product)" :editable="$canUpdate" />
                                @if ($canCreate)
                                    <form method="POST" action="{{ route('admin.products.duplicate', $product) }}" class="inline" x-data
                                          x-confirm="{ title: '复制商品', message: @js('把「'.$product->name.'」复制成一个未上架的新商品（'.ProductDuplicator::summary($product).'）。'), confirmText: '复制' }">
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
