@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\Banner::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\Banner::class);
@endphp
<x-layouts.admin title="首页轮播图">
    <div class="w-full space-y-6">
        <x-admin.page-header title="首页轮播图" description="前台首页顶部的主推轮播，按排序号从小到大显示。没有显示中的轮播图时，首页显示默认横幅。">
            <x-slot:actions>
                <a href="{{ route('home') }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 查看首页</a>
                @can('create', App\Models\Banner::class)
                    <a href="{{ route('admin.banners.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新增轮播图</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.table :is-empty="$banners->isEmpty()" empty="还没有轮播图" empty-hint="现在首页顶部显示默认横幅。添加轮播图后，首页顶部改为轮流显示这些图片。">
            <x-slot:emptyAction>
                @can('create', App\Models\Banner::class)
                    <a href="{{ route('admin.banners.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加第一个轮播图</a>
                @endcan
            </x-slot:emptyAction>
            <x-slot:head>
                <th class="w-20">排序</th>
                <th>轮播图</th>
                <th>链接</th>
                <th>显示时间</th>
                <th>状态</th>
                <th>启用</th>
                <th class="w-24 text-right">操作</th>
            </x-slot:head>
            @foreach ($banners as $banner)
                @php([$statusLabel, $statusColor] = $banner->scheduleStatus())
                <tr>
                    <td class="font-mono text-slate-500">{{ $banner->sort_order }}</td>
                    <td>
                        <a href="{{ route('admin.banners.edit', $banner) }}" class="flex items-center gap-3">
                            <span class="adm-checker flex h-12 w-28 shrink-0 items-center justify-center overflow-hidden rounded-lg ring-1 ring-slate-200">
                                <img src="{{ $banner->imageUrl() }}" alt="" class="h-full w-full object-cover" loading="lazy">
                            </span>
                            <span class="min-w-0">
                                <span class="block max-w-[320px] truncate font-bold text-slate-800 hover:text-sky-700">{{ $banner->title_zh ?: $banner->title }}</span>
                                @if ($banner->subtitle)
                                    <span class="block max-w-[320px] truncate text-[11px] text-slate-400">{{ $banner->subtitle }}</span>
                                @endif
                            </span>
                        </a>
                    </td>
                    <td class="max-w-[200px] truncate font-mono text-xs text-slate-500">{{ $banner->link ?: '—' }}</td>
                    <td class="text-xs text-slate-500">
                        {{ $banner->starts_at?->format('Y-m-d H:i') ?? '立即' }} → {{ $banner->ends_at?->format('Y-m-d H:i') ?? '一直' }}
                    </td>
                    <td><x-admin.badge :color="$statusColor">{{ $statusLabel }}</x-admin.badge></td>
                    <td><x-admin.toggle :url="route('admin.banners.toggle', $banner)" field="is_active" :checked="$banner->is_active" :label="'启用 '.$banner->title" :disabled="! $canUpdate" /></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <x-admin.edit-link :href="route('admin.banners.edit', $banner)" :editable="$canUpdate" />
                            @if ($canDelete)
                                <x-admin.delete-button :action="route('admin.banners.destroy', $banner)" title="删除轮播图" :message="'删除「'.$banner->title.'」。图片文件仍保留在文件管理器里。'" />
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>
</x-layouts.admin>
