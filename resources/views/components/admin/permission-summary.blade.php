{{--
    只读的权限概览：按菜单分组，每个模块列出已有的动作（查看/新增/编辑/删除为蓝色，特殊操作为橙色）。
    <x-admin.permission-summary :granted="$role->grantedPermissions()" />
--}}
@props(['granted' => [], 'columns' => 'sm:grid-cols-2 xl:grid-cols-3'])
<div {{ $attributes->class(['grid gap-3', $columns]) }}>
    @foreach (App\Enums\AdminPermission::groups() as $group)
        <div class="rounded-xl border border-slate-200 p-4">
            <div class="mb-2.5 text-[11px] font-bold tracking-wider text-slate-400 uppercase">{{ $group['title'] }}</div>
            <ul class="space-y-2.5">
                @foreach ($group['modules'] as $module)
                    @php
                        $actions = array_values(array_filter(
                            App\Enums\AdminPermission::ofModule($module['key']),
                            fn ($p) => in_array($p->value, $granted, true),
                        ));
                    @endphp
                    <li class="flex items-start justify-between gap-3">
                        <span @class(['shrink-0 text-[13px] font-semibold whitespace-nowrap', 'text-slate-800' => $actions, 'text-slate-300' => ! $actions])>{{ $module['label'] }}</span>
                        <span class="flex flex-wrap justify-end gap-1">
                            @forelse ($actions as $permission)
                                <span @class(['rounded-md px-1.5 py-0.5 text-[11px] font-semibold', 'bg-sky-50 text-sky-700' => $permission->isCrud(), 'bg-amber-50 text-amber-700' => ! $permission->isCrud()])>{{ $permission->label() }}</span>
                            @empty
                                <span class="text-[11px] text-slate-300">无权限</span>
                            @endforelse
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</div>
