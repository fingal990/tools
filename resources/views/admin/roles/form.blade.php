@php
    $editing = $role->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $role);
    $color = (string) old('color', $role->color ?: 'gray');
    $title = $editing ? ($readonly ? '查看角色：' : '编辑角色：').$role->name : '新建角色';
@endphp
<x-layouts.admin :title="$editing ? $role->name : '新建角色'">
    <form method="POST" action="{{ $editing ? route('admin.roles.update', $role) : route('admin.roles.store') }}" class="w-full space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice :message="$role->is_system ? '超级管理员是内置角色，固定拥有全部权限，不能修改或删除。' : '你的角色没有编辑角色的权限，只能查看。需要修改请联系超级管理员。'" />
        @endif

        <x-admin.page-header :title="$title" :back="route('admin.roles.index')"
                             :description="match (true) {
                                 $readonly => '有 '.$role->admins()->count().' 个账号使用这个角色。',
                                 $editing => '修改后，使用这个角色的 '.$role->admins()->count().' 个账号立即按新权限生效。',
                                 default => '先填名称，再在下面的权限表里勾选这个角色能做的事。',
                             }" />

        @if ($source)
            <div class="flex items-center gap-3 rounded-2xl border border-sky-200 bg-sky-50 px-5 py-3 text-[13px] text-sky-800" role="status">
                <x-admin.icon name="copy" class="h-4 w-4 shrink-0" />
                <span>已复制「{{ $source->name }}」的权限，修改名称和权限后保存为新角色。@if ($grantable !== null && count($selected) < count($source->grantedPermissions()))你自己没有的权限没有复制过来。@endif</span>
            </div>
        @endif

        <fieldset @disabled($readonly) class="min-w-0">
            <x-admin.settings-panel title="角色" description="给员工账号分配角色后，员工只能看到和操作这个角色勾选的内容。">
                <x-admin.settings-group number="1" title="名称和说明">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="name" label="角色名称" :value="$role->name" required maxlength="50" placeholder="例如：客服专员" />
                        <x-admin.field name="color" label="标签颜色" required>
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
                        <x-admin.textarea name="description" label="说明" :value="$role->description" rows="2" maxlength="500" wrapper-class="sm:col-span-2"
                                          :hint="$readonly ? null : '写清楚这个角色负责什么，分配账号时会显示。'" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="权限"
                                        :description="$readonly
                                            ? '每行一个模块，勾选的是这个角色拥有的权限。'
                                            : '每行是一个模块，「查看 / 新增 / 编辑 / 删除」各占一列，模块特有的操作在「特殊操作」列；勾选任何一项都会自动勾上这一行的「查看」，取消「查看」会清空这一行。'">
                    @if ($permissionError = $errors->first('permissions') ?: $errors->first('permissions.*'))
                        <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-[13px] font-semibold text-rose-700" role="alert">{{ $permissionError }}</p>
                    @endif
                    <x-admin.permission-matrix :selected="old('permissions', $selected)" :readonly="$readonly" :grantable="$grantable" :presets="$presets" />
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </fieldset>

        <x-admin.form-actions :submit="$editing ? '保存修改' : '创建角色'" :cancel="route('admin.roles.index')" :readonly="$readonly" />
    </form>
</x-layouts.admin>
