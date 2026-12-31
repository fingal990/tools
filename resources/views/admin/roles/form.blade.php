@php
    $admin = auth('admin')->user();
    $editing = $role->exists;
    $readonly = $editing && ! $admin->can('update', $role);
    $color = (string) old('color', $role->color ?: 'gray');
    $title = $editing ? ($readonly ? '查看角色：' : '编辑角色：').$role->name : '新建角色';
    $description = '给员工账号分配角色后，员工只能看到和操作这个角色勾选的内容。'.match (true) {
        $readonly => '',
        $editing => '修改后，使用这个角色的账号立即按新权限生效。',
        default => '先填名称，再在下面的权限表里勾选这个角色能做的事。',
    };
@endphp
<x-layouts.admin :title="$editing ? $role->name : '新建角色'">
    <x-admin.edit-page :title="$title" :description="$description"
                       :back="route('admin.roles.index')"
                       :action="$editing ? route('admin.roles.update', $role) : route('admin.roles.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :readonly-message="$role->is_system ? '超级管理员是内置角色，固定拥有全部权限，不能修改或删除。' : '你的角色没有编辑角色的权限，只能查看。需要修改请联系超级管理员。'"
                       :submit="$editing ? '保存修改' : '创建角色'" publish-title="角色状态"
                       :status="$role->is_system ? '内置' : null" :status-color="$role->is_system ? 'slate' : null" wide>
        @if ($source)
            <div class="flex items-center gap-3 rounded-2xl border border-sky-200 bg-sky-50 px-5 py-3 text-[13px] text-sky-800" role="status">
                <x-admin.icon name="copy" class="h-4 w-4 shrink-0" />
                <span>已复制「{{ $source->name }}」的权限，修改名称和权限后保存为新角色。@if ($grantable !== null && count($selected) < count($source->grantedPermissions()))你自己没有的权限没有复制过来。@endif</span>
            </div>
        @endif

        <x-admin.form-section icon="tag" title="名称和说明" en="Name & Description" required>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="name" label="角色名称" en="Role Name" :value="$role->name" required maxlength="50" placeholder="例如：客服专员" />
                <x-admin.field name="color" label="标签颜色" en="Tag Color" required>
                    <div class="flex flex-wrap gap-2">
                        @foreach (App\Models\Role::COLORS as $key => $label)
                            <label class="cursor-pointer">
                                <input type="radio" name="color" value="{{ $key }}" class="peer sr-only" @checked($color === $key)>
                                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-600 transition peer-checked:border-slate-900 peer-checked:text-slate-900 peer-checked:ring-2 peer-checked:ring-slate-200 peer-focus-visible:ring-2 peer-focus-visible:ring-sky-300 hover:border-slate-300">
                                    <span class="h-2.5 w-2.5 rounded-full {{ App\Models\Role::TONES[$key]['dot'] }}"></span>{{ $label }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                </x-admin.field>
                <x-admin.textarea name="description" label="说明" en="Description" :value="$role->description" rows="2" maxlength="500" wrapper-class="sm:col-span-2"
                                  :hint="$readonly ? null : '写清楚这个角色负责什么，分配账号时会显示。'" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="shield" tone="indigo" title="权限" en="Permissions"
                              :description="$readonly
                                  ? '每行一个模块，勾选的是这个角色拥有的权限。'
                                  : '每行是一个模块，「查看 / 新增 / 编辑 / 删除」各占一列，模块特有的操作在「特殊操作」列；勾选任何一项都会自动勾上这一行的「查看」，取消「查看」会清空这一行。'">
            @if ($permissionError = $errors->first('permissions') ?: $errors->first('permissions.*'))
                <p class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-[13px] font-semibold text-rose-700" role="alert">{{ $permissionError }}</p>
            @endif
            <x-admin.permission-matrix :selected="old('permissions', $selected)" :readonly="$readonly" :grantable="$grantable" :presets="$presets" class="[&_td:first-child]:whitespace-nowrap" />
        </x-admin.form-section>

        @if ($editing)
            <x-slot:aside>
                <x-admin.side-card title="使用这个角色的账号" :badge="$adminCount.' 个'"
                                   :links="$adminCount > 0 && $admin->can('viewAny', App\Models\Admin::class) ? [['在员工列表里查看', route('admin.admins.index', ['role' => $role->id])]] : []">
                    <p>有 <strong class="font-mono text-slate-900">{{ $adminCount }}</strong> 个员工账号使用这个角色。</p>
                </x-admin.side-card>
            </x-slot:aside>
        @endif
    </x-admin.edit-page>
</x-layouts.admin>
