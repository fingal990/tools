@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\ProjectCase::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\ProjectCase::class);
@endphp
<x-layouts.admin title="工程案例">
    <div class="w-full space-y-6">
        <x-admin.page-header title="工程案例" description="前台 Projects 栏目展示的项目。打开「首页推荐」的案例会显示在首页。">
            <x-slot:actions>
                @if (Route::has('projects.index'))
                    <a href="{{ route('projects.index') }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 前台查看</a>
                @endif
                @can('create', App\Models\ProjectCase::class)
                    <a href="{{ route('admin.project-cases.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新增案例</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.filter-bar placeholder="搜索标题、地点、应用场景或屏幕规格…" :filters="['application']">
            @if ($applications->isNotEmpty())
                <select name="application" class="adm-input w-auto min-w-[160px]" onchange="this.form.submit()" aria-label="应用场景">
                    <option value="">全部应用场景</option>
                    @foreach ($applications as $application)
                        <option value="{{ $application }}" @selected(request('application') === $application)>{{ $application }}</option>
                    @endforeach
                </select>
            @endif
        </x-admin.filter-bar>

        <div x-data="adminBulk(@js($cases->pluck('id')))">
            <x-admin.table :paginator="$cases" empty="还没有工程案例" empty-hint="添加项目照片、地点和使用的屏幕，增加客户信任。">
                <x-slot:emptyAction>
                    @can('create', App\Models\ProjectCase::class)
                        <a href="{{ route('admin.project-cases.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个案例</a>
                    @endcan
                </x-slot:emptyAction>
                <x-slot:toolbar>
                    @if ($canDelete)
                        <x-admin.bulk-bar :delete="route('admin.project-cases.bulk-destroy')" label="个案例" />
                    @endif
                </x-slot:toolbar>
                <x-slot:head>
                    @if ($canDelete)
                        <th class="w-10"><input type="checkbox" @change="toggleAll()" :checked="allSelected" aria-label="全选"></th>
                    @endif
                    <th><x-admin.sort-link column="title" label="案例" :current="$sort" /></th>
                    <th>应用场景</th>
                    <th><x-admin.sort-link column="year" label="年份" :current="$sort" /></th>
                    <th class="text-right">相关商品</th>
                    <th><x-admin.sort-link column="sort" label="排序" :current="$sort" /></th>
                    <th>前台显示</th>
                    <th>首页推荐</th>
                    <th class="w-24 text-right">操作</th>
                </x-slot:head>
                @foreach ($cases as $case)
                    <tr>
                        @if ($canDelete)
                            <td><input type="checkbox" x-model.number="selected" value="{{ $case->id }}" aria-label="选择 {{ $case->title }}"></td>
                        @endif
                        <td>
                            <a href="{{ route('admin.project-cases.edit', $case) }}" class="flex items-center gap-3">
                                <span class="adm-checker flex h-12 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg ring-1 ring-slate-200">
                                    @if ($case->coverUrl())
                                        <img src="{{ $case->coverUrl() }}" alt="" class="h-full w-full object-cover" loading="lazy">
                                    @else
                                        <x-admin.icon name="photo" class="h-5 w-5 text-slate-300" />
                                    @endif
                                </span>
                                <span class="min-w-0">
                                    <span class="block max-w-[320px] truncate font-bold text-slate-800 hover:text-sky-700">{{ $case->title_zh ?: $case->title }}</span>
                                    <span class="block max-w-[320px] truncate text-[11px] text-slate-400">{{ collect([$case->location, $case->country ? config('countries.'.$case->country) : null, $case->screen_spec])->filter()->implode(' · ') }}</span>
                                </span>
                            </a>
                        </td>
                        <td class="text-slate-600">{{ $case->application ?: '—' }}</td>
                        <td class="font-mono text-slate-500">{{ $case->year ?: '—' }}</td>
                        <td class="text-right font-mono">{{ $case->products_count }}</td>
                        <td class="font-mono text-slate-500">{{ $case->sort_order }}</td>
                        <td><x-admin.toggle :url="route('admin.project-cases.toggle', $case)" field="is_active" :checked="$case->is_active" :label="'前台显示 '.$case->title" :disabled="! $canUpdate" /></td>
                        <td><x-admin.toggle :url="route('admin.project-cases.toggle', $case)" field="is_featured" :checked="$case->is_featured" :label="'首页推荐 '.$case->title" :disabled="! $canUpdate" /></td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                <x-admin.edit-link :href="route('admin.project-cases.edit', $case)" :editable="$canUpdate" />
                                @if ($canDelete)
                                    <x-admin.delete-button :action="route('admin.project-cases.destroy', $case)" title="删除案例" :message="'删除「'.$case->title.'」。前台链接会打不开。'" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        </div>
    </div>
</x-layouts.admin>
