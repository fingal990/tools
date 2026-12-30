@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\SpecTemplate::class);
    $canDelete = $listAdmin->can('delete', App\Models\SpecTemplate::class);
@endphp
<x-layouts.admin title="参数模板">
    <div class="w-full space-y-6">
        <x-admin.page-header title="参数模板"
                             description="参数模板规定一类商品要填哪些参数。分类选好模板后，在这个分类里新建商品会自动用它；填好的参数显示在前台商品页的参数表、对比页和 PDF 报价单里。">
            <x-slot:actions>
                @can('create', App\Models\SpecTemplate::class)
                    <a href="{{ route('admin.spec-templates.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新建模板</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        @if ($unassigned > 0)
            <div class="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3 text-[13px] text-amber-900" role="status">
                <x-admin.icon name="info" class="h-4 w-4 shrink-0" />
                <span>有 {{ $unassigned }} 个顶级分类还没有选择参数模板。在 <a href="{{ route('admin.categories.index') }}" class="font-bold underline">分类管理</a> 里编辑分类，在「发布设置」选择模板；子分类没选时沿用上级分类的模板。</span>
            </div>
        @endif

        <x-admin.table :is-empty="$templates->isEmpty()" empty="还没有参数模板" empty-hint="先建一个模板，列出这类商品要填的参数，再到分类管理里给分类选用。">
            <x-slot:emptyAction>
                @can('create', App\Models\SpecTemplate::class)
                    <a href="{{ route('admin.spec-templates.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个参数模板</a>
                @endcan
            </x-slot:emptyAction>
            <x-slot:head>
                <th>模板</th>
                <th>LED 核心参数</th>
                <th>报价配套</th>
                <th class="text-right">参数</th>
                <th>使用的分类</th>
                <th class="text-right">商品</th>
                <th class="w-24 text-right">操作</th>
            </x-slot:head>
            @foreach ($templates as $template)
                <tr>
                    <td class="max-w-sm">
                        <a href="{{ route('admin.spec-templates.edit', $template) }}" class="block font-bold text-slate-800 hover:text-sky-700">{{ $template->name }}</a>
                        @if ($template->description)
                            <span class="mt-0.5 line-clamp-2 block text-[11px] text-slate-400">{{ $template->description }}</span>
                        @endif
                    </td>
                    <td>
                        @if ($template->uses_led_specs)
                            <x-admin.badge color="primary">显示</x-admin.badge>
                        @else
                            <x-admin.badge>不显示</x-admin.badge>
                        @endif
                    </td>
                    <td>
                        @if ($template->uses_quote_components)
                            <x-admin.badge color="primary">显示</x-admin.badge>
                        @else
                            <x-admin.badge>不显示</x-admin.badge>
                        @endif
                    </td>
                    <td class="text-right font-mono">{{ $template->fields_count }}</td>
                    <td class="max-w-xs text-[12px] text-slate-600">
                        @forelse ($template->categories->take(4) as $category)
                            <span class="mr-1 inline-block rounded-md bg-slate-100 px-1.5 py-0.5">{{ $category->name_zh ?: $category->name }}</span>
                        @empty
                            <span class="text-slate-400">—</span>
                        @endforelse
                        @if ($template->categories->count() > 4)
                            <span class="text-slate-400">等 {{ $template->categories->count() }} 个</span>
                        @endif
                    </td>
                    <td class="text-right font-mono">{{ $template->products_count }}</td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <x-admin.edit-link :href="route('admin.spec-templates.edit', $template)" :editable="$canUpdate" />
                            @if ($canDelete)
                                <x-admin.delete-button :action="route('admin.spec-templates.destroy', $template)" title="删除参数模板"
                                                       :message="'删除「'.$template->name.'」后，'.($template->products_count ? $template->products_count.' 个商品已填写的模板参数值会一起删除，这些商品改为不使用模板（编辑页显示全部区块）；' : '').'选用它的分类改为没有模板。'" />
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>
</x-layouts.admin>
