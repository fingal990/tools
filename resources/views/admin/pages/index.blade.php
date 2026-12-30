@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\Page::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\Page::class);
    $canBulk = $canDelete;
    $canCreate = $listAdmin->can('create', App\Models\Page::class);
@endphp
<x-layouts.admin title="页面管理">
    <div class="w-full space-y-6">
        <x-admin.page-header title="页面管理" description="关于我们、联系我们、配送说明、退货退款、支付方式、隐私政策等独立页面。可以选择显示在页脚的哪一栏，或加到顶部导航。">
            <x-slot:actions>
                @can('create', App\Models\Page::class)
                    <a href="{{ route('admin.pages.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新建页面</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        @if ($missingPresets && $canCreate)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-sky-200 bg-sky-50 px-5 py-3.5 text-[13px] text-sky-900" role="status">
                <div class="flex min-w-0 items-start gap-3">
                    <x-admin.icon name="sparkles" class="mt-0.5 h-4 w-4 shrink-0 text-sky-600" />
                    <span>
                        <strong>缺少 {{ count($missingPresets) }} 个常用页面：</strong>{{ implode('、', $missingPresets) }}。
                        <span class="text-sky-700">一键生成中英文模板（存为草稿），把方括号里的内容改成你店铺的信息后再发布。</span>
                    </span>
                </div>
                <form method="POST" action="{{ route('admin.pages.presets') }}">
                    @csrf
                    <button type="submit" class="adm-btn adm-btn-primary adm-btn-sm"><x-admin.icon name="plus" class="h-3.5 w-3.5" /> 一键生成</button>
                </form>
            </div>
        @endif

        @if ($legacyShippingReturns && $legacyShippingReturns->is_published)
            <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3.5 text-[13px] text-amber-900" role="status">
                <x-admin.icon name="info" class="h-4 w-4 shrink-0 text-amber-600" />
                <span>旧的「{{ $legacyShippingReturns->title_zh ?: $legacyShippingReturns->title }}」页面和新的「配送说明」「退货退款」内容重复，确认新页面写好后，可以关闭旧页面的「发布」。</span>
                <a href="{{ route('admin.pages.edit', $legacyShippingReturns) }}" class="font-bold text-amber-800 underline">编辑旧页面</a>
            </div>
        @endif

        <x-admin.filter-bar placeholder="搜索页面标题…" />

        <x-admin.table :paginator="$pages" empty="还没有页面"
                       :empty-hint="'关于我们、隐私政策这类页面在这里添加。'.($missingPresets && $canCreate ? '点上面的「一键生成」可以先生成常用页面的模板。' : '')">
            <x-slot:emptyAction>
                @if ($canCreate)
                    <a href="{{ route('admin.pages.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个页面</a>
                @endif
            </x-slot:emptyAction>
            <x-slot:head>
                <th><x-admin.sort-link column="title" label="页面" :current="$sort" /></th>
                <th>访问路径</th>
                <th>已发布</th>
                <th>页脚显示</th>
                <th>页脚分栏</th>
                <th>顶部导航</th>
                <th class="text-right"><x-admin.sort-link column="sort" label="排序" :current="$sort" /></th>
                <th><x-admin.sort-link column="updated" label="更新时间" :current="$sort" /></th>
                <th class="w-28 text-right">操作</th>
            </x-slot:head>
            @foreach ($pages as $page)
                <tr>
                    <td>
                        <a href="{{ route('admin.pages.edit', $page) }}" class="block font-bold text-slate-800 hover:text-sky-700">{{ $page->title_zh ?: $page->title }}
                            @if ($page->isContact())
                                <x-admin.badge color="info" class="ml-1 align-middle">留言表单</x-admin.badge>
                            @endif
                        </a>
                        @if ($page->title_zh)
                            <span class="text-[11px] text-slate-400">{{ $page->title }}</span>
                        @endif
                    </td>
                    <td class="font-mono text-xs text-slate-500">/pages/{{ $page->slug }}</td>
                    <td><x-admin.toggle :url="route('admin.pages.toggle', $page)" field="is_published" :checked="$page->is_published" :label="'发布 '.$page->title" :disabled="! $canUpdate" /></td>
                    <td><x-admin.toggle :url="route('admin.pages.toggle', $page)" field="show_in_footer" :checked="$page->show_in_footer" :label="'页脚显示 '.$page->title" :disabled="! $canUpdate" /></td>
                    <td class="text-slate-600">{{ $page->footerGroupLabel() }}</td>
                    <td><x-admin.toggle :url="route('admin.pages.toggle', $page)" field="show_in_header" :checked="$page->show_in_header" :label="'顶部导航显示 '.$page->title" :disabled="! $canUpdate" /></td>
                    <td class="text-right font-mono">{{ $page->sort_order }}</td>
                    <td class="text-slate-500">{{ $page->updated_at?->format('Y-m-d H:i') }}</td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            @if ($page->is_published)
                                <a href="{{ route('pages.show', $page) }}" target="_blank" rel="noopener" class="adm-icon-btn" title="在前台查看" aria-label="在前台查看"><x-admin.icon name="external" class="h-4 w-4" /></a>
                            @endif
                            <x-admin.edit-link :href="route('admin.pages.edit', $page)" :editable="$canUpdate" />
                            @if ($canDelete)
                                <x-admin.delete-button :action="route('admin.pages.destroy', $page)" title="删除页面" :message="'删除「'.$page->title.'」。指向它的链接会打不开。'" />
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>
</x-layouts.admin>
