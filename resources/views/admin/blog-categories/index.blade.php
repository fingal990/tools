@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\BlogCategory::class);
    $canDelete = $listAdmin->can('delete', App\Models\BlogCategory::class);
@endphp
<x-layouts.admin title="博客分类">
    <div class="w-full space-y-6">
        <x-admin.page-header title="博客分类" description="文章按分类显示在前台博客页的标签里。停用的分类不在前台显示，但分类下的文章仍然可以打开。">
            <x-slot:actions>
                @can('create', App\Models\BlogCategory::class)
                    <a href="{{ route('admin.blog-categories.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新增分类</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.filter-bar placeholder="搜索分类名称…" :filters="['active']">
            <select name="active" class="adm-input w-auto min-w-[140px]" onchange="this.form.submit()" aria-label="前台显示">
                <option value="">全部状态</option>
                <option value="yes" @selected(request('active') === 'yes')>前台显示</option>
                <option value="no" @selected(request('active') === 'no')>已停用</option>
            </select>
        </x-admin.filter-bar>

        <x-admin.table :paginator="$categories" empty="还没有博客分类" empty-hint="文章可以不选分类，以后再整理也可以。">
            <x-slot:emptyAction>
                @can('create', App\Models\BlogCategory::class)
                    <a href="{{ route('admin.blog-categories.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个博客分类</a>
                @endcan
            </x-slot:emptyAction>
            <x-slot:head>
                <th><x-admin.sort-link column="name" label="分类" :current="$sort" /></th>
                <th>URL 别名</th>
                <th class="text-right"><x-admin.sort-link column="posts" label="文章数" :current="$sort" /></th>
                <th class="text-right"><x-admin.sort-link column="sort" label="排序" :current="$sort" /></th>
                <th>前台显示</th>
                <th class="w-24 text-right">操作</th>
            </x-slot:head>
            @foreach ($categories as $category)
                <tr>
                    <td>
                        <a href="{{ route('admin.blog-categories.edit', $category) }}" class="flex items-center gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-sky-50 text-sky-600 ring-1 ring-sky-100"><x-admin.icon name="folder-open" class="h-4 w-4" /></span>
                            <span>
                                <span class="block font-bold text-slate-800 hover:text-sky-700">{{ $category->name_zh ?: $category->name }}</span>
                                @if ($category->name_zh)
                                    <span class="block text-[11px] text-slate-400">{{ $category->name }}</span>
                                @endif
                            </span>
                        </a>
                    </td>
                    <td class="font-mono text-xs text-slate-500">/blog/category/{{ $category->slug }}</td>
                    <td class="text-right font-mono">{{ $category->posts_count }}</td>
                    <td class="text-right font-mono">{{ $category->sort_order }}</td>
                    <td><x-admin.toggle :url="route('admin.blog-categories.toggle', $category)" field="is_active" :checked="$category->is_active" :label="'在前台显示 '.$category->name" :disabled="! $canUpdate" /></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <x-admin.edit-link :href="route('admin.blog-categories.edit', $category)" :editable="$canUpdate" />
                            @if ($canDelete)
                                <x-admin.delete-button :action="route('admin.blog-categories.destroy', $category)" title="删除博客分类"
                                                       :message="$category->posts_count > 0 ? '这个分类下的 '.$category->posts_count.' 篇文章会变成未分类，文章本身不受影响。' : '删除「'.$category->name.'」后无法恢复。'" />
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>
</x-layouts.admin>
