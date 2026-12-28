@php
    $me = auth('admin')->user();
    $groups = App\Enums\AdminPermission::groups();
    $total = count(App\Enums\AdminPermission::cases());
    $canCreate = $me->can('create', App\Models\Role::class);
    $canSeeAdmins = $me->can('viewAny', App\Models\Admin::class);
@endphp
<x-layouts.admin title="角色与权限">
    <div class="w-full space-y-6">
        <x-admin.page-header title="员工与权限" description="角色决定员工能看到哪些菜单、能做哪些操作。每个模块分开设置查看、新增、编辑、删除和特殊操作。">
            <x-slot:actions>
                @if ($canCreate)
                    <a href="{{ route('admin.roles.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 新建角色</a>
                @endif
            </x-slot:actions>
        </x-admin.page-header>

        @include('admin.admins.partials.header', ['active' => 'roles'])

        <div class="space-y-4">
            @foreach ($roles as $role)
                @php
                    $granted = $role->grantedPermissions();
                    $canEdit = $me->can('update', $role);
                    $canDelete = $me->can('delete', $role);
                @endphp
                <article class="adm-card overflow-hidden" x-data="{ open: false }">
                    <div class="flex flex-wrap items-start gap-4 p-5 sm:p-6">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ring-1 {{ $role->tone('tile') }}">
                            <x-admin.icon :name="$role->is_system ? 'shield' : 'key'" class="h-5 w-5" />
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-[15px] font-extrabold text-slate-900">{{ $role->name }}</h3>
                                <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-500">{{ $role->key ?? '自定义' }}</span>
                                @if ($role->is_system)
                                    <x-admin.badge color="gray"><x-admin.icon name="lock" class="h-3 w-3" /> 全部权限（不可修改）</x-admin.badge>
                                @else
                                    <x-admin.badge color="primary">可配置</x-admin.badge>
                                @endif
                            </div>
                            @if ($role->description)
                                <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ $role->description }}</p>
                            @endif

                            <div class="mt-3 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-slate-500">
                                <span class="inline-flex items-center gap-1.5">
                                    <x-admin.icon name="users" class="h-3.5 w-3.5" />
                                    @if ($canSeeAdmins && $role->admins_count > 0)
                                        <a href="{{ route('admin.admins.index', ['role' => $role->id]) }}" class="font-bold text-slate-700 hover:text-sky-700">{{ $role->admins_count }} 个账号</a>
                                    @else
                                        <span class="font-bold text-slate-700">{{ $role->admins_count }} 个账号</span>
                                    @endif
                                </span>
                                <span class="inline-flex min-w-[220px] items-center gap-2">
                                    <span class="h-1.5 w-28 overflow-hidden rounded-full bg-slate-100">
                                        <span class="block h-full rounded-full {{ $role->tone('bar') }}" style="width: {{ $role->coverage() }}%"></span>
                                    </span>
                                    <span><strong class="font-mono text-slate-700">{{ count($granted) }}</strong> / {{ $total }} 项权限</span>
                                </span>
                            </div>
                        </div>

                        <div class="flex items-center gap-1">
                            <a href="{{ route('admin.roles.edit', $role) }}" class="adm-btn adm-btn-secondary adm-btn-sm">
                                <x-admin.icon :name="$canEdit ? 'pencil' : 'eye'" class="h-3.5 w-3.5" /> {{ $canEdit ? '编辑' : '查看' }}
                            </a>
                            @if ($canCreate)
                                <a href="{{ route('admin.roles.create', ['from' => $role->id]) }}" class="adm-icon-btn" title="复制为新角色" aria-label="复制为新角色"><x-admin.icon name="copy" class="h-4 w-4" /></a>
                            @endif
                            @if ($canDelete)
                                @if ($role->admins_count > 0)
                                    <button type="button" class="adm-icon-btn cursor-not-allowed opacity-40" disabled title="有 {{ $role->admins_count }} 个账号正在使用，不能删除" aria-label="不能删除"><x-admin.icon name="trash" class="h-4 w-4" /></button>
                                @else
                                    <x-admin.delete-button :action="route('admin.roles.destroy', $role)" title="删除角色" :message="'删除角色「'.$role->name.'」后无法恢复。'" />
                                @endif
                            @endif
                        </div>
                    </div>

                    <button type="button" class="flex w-full items-center justify-between border-t border-slate-100 bg-slate-50/60 px-5 py-2.5 text-xs font-bold text-slate-500 transition hover:bg-slate-50 hover:text-slate-800 sm:px-6"
                            @click="open = !open" :aria-expanded="open">
                        <span x-text="open ? '收起权限明细' : '展开权限明细'">展开权限明细</span>
                        <x-admin.icon name="down" class="h-4 w-4 transition" x-bind:class="open && 'rotate-180'" />
                    </button>
                    <div x-show="open" x-collapse x-cloak>
                        <div class="grid gap-3 border-t border-slate-100 p-5 sm:grid-cols-2 sm:p-6 xl:grid-cols-3">
                            @foreach ($groups as $group)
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
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</x-layouts.admin>
