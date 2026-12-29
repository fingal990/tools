@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\Category::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\Category::class);
    $canBulk = $canDelete;
@endphp
<x-layouts.admin title="分类管理">
    <div class="w-full space-y-6">
        <x-admin.page-header title="分类管理" description="分类组成店铺的导航菜单。可以有多级子分类，排序数字小的排在前面。">
            <x-slot:actions>
                @can('create', App\Models\Category::class)
                    <a href="{{ route('admin.categories.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新增分类</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.filter-bar placeholder="搜索分类名称…" :filters="['parent', 'active']">
            <select name="parent" class="adm-input w-auto min-w-[160px]" onchange="this.form.submit()" aria-label="上级分类">
                <option value="">全部层级</option>
                <option value="top" @selected(request('parent') === 'top')>只看顶级分类</option>
                @foreach ($parents as $parent)
                    <option value="{{ $parent->id }}" @selected(request('parent') === (string) $parent->id)>{{ $parent->name_zh ?: $parent->name }} 的子分类</option>
                @endforeach
            </select>
            <select name="active" class="adm-input w-auto min-w-[130px]" onchange="this.form.submit()" aria-label="前台显示">
                <option value="">全部状态</option>
                <option value="yes" @selected(request('active') === 'yes')>前台显示</option>
                <option value="no" @selected(request('active') === 'no')>已隐藏</option>
            </select>
        </x-admin.filter-bar>

        <div x-data="adminBulk(@js($categories->pluck('id')))">
            <x-admin.table :paginator="$categories" empty="没有符合条件的分类">
                <x-slot:toolbar>
                    @if ($canBulk)
                    <x-admin.bulk-bar :delete="$canDelete ? route('admin.categories.bulk-destroy') : null" label="个分类" confirm="子分类会变成顶级分类，商品不会被删除。" />
                    @endif
                </x-slot:toolbar>
                <x-slot:head>
                    @if ($canBulk)
                        <th class="w-10"><input type="checkbox" @change="toggleAll()" :checked="allSelected" aria-label="全选"></th>
                    @endif
                    <th><x-admin.sort-link column="name" label="分类" :current="$sort" /></th>
                    <th>上级分类</th>
                    <th class="text-right"><x-admin.sort-link column="products" label="商品数" :current="$sort" /></th>
                    <th class="text-right"><x-admin.sort-link column="sort" label="排序" :current="$sort" /></th>
                    <th>前台显示</th>
                    <th class="w-24 text-right">操作</th>
                </x-slot:head>
                @foreach ($categories as $category)
                    <tr>
                        @if ($canBulk)
                            <td><input type="checkbox" x-model.number="selected" value="{{ $category->id }}" aria-label="选择 {{ $category->name }}"></td>
                        @endif
                        <td>
                            <a href="{{ route('admin.categories.edit', $category) }}" class="flex items-center gap-3">
                                <span class="adm-checker flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg ring-1 ring-slate-200">
                                    @if ($category->image)
                                        <img src="{{ Storage::disk('public')->url($category->image) }}" alt="" class="h-full w-full object-cover" loading="lazy">
                                    @else
                                        <x-admin.icon name="folder" class="h-4 w-4 text-slate-300" />
                                    @endif
                                </span>
                                <span>
                                    <span class="block font-bold text-slate-800 hover:text-sky-700">{{ $category->name_zh ?: $category->name }}</span>
                                    <span class="block text-[11px] text-slate-400">{{ $category->name_zh ? $category->name.' · ' : '' }}/{{ $category->slug }}</span>
                                </span>
                            </a>
                        </td>
                        <td class="text-slate-500">{{ $category->parent ? ($category->parent->name_zh ?: $category->parent->name) : '—' }}</td>
                        <td class="text-right font-mono">{{ $category->products_count }}</td>
                        <td class="text-right font-mono">{{ $category->sort_order }}</td>
                        <td><x-admin.toggle :url="route('admin.categories.toggle', $category)" field="is_active" :checked="$category->is_active" :label="'在前台显示 '.$category->name" :disabled="! $canUpdate" /></td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                <x-admin.edit-link :href="route('admin.categories.edit', $category)" :editable="$canUpdate" />
                                @if ($canDelete)
                                    <x-admin.delete-button :action="route('admin.categories.destroy', $category)" title="删除分类" :message="'删除「'.$category->name.'」。子分类会变成顶级分类，商品不会被删除。'" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        </div>
    </div>
</x-layouts.admin>
