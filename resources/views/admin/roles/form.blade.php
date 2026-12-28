@php
    $editing = $role->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $role);
    $color = (string) old('color', $role->color ?: 'gray');
    $title = $editing ? ($readonly ? '查看角色：' : '编辑角色：').$role->name : '新建角色';
@endphp
<x-layouts.admin :title="$editing ? $role->name : '新建角色'">
    <form method="POST" action="{{ $editing ? route('admin.roles.update', $role) : route('admin.roles.store') }}" class="mx-auto w-full max-w-6xl space-y-6">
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
                             }">
            <x-slot:actions>
                @unless ($readonly)
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '创建角色' }}</button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        @if ($source)
            <div class="flex items-center gap-3 rounded-2xl border border-sky-200 bg-sky-50 px-5 py-3 text-[13px] text-sky-800" role="status">
                <x-admin.icon name="copy" class="h-4 w-4 shrink-0" />
                <span>已复制「{{ $source->name }}」的权限，修改名称和权限后保存为新角色。@if ($grantable !== null && count($selected) < count($source->grantedPermissions()))你自己没有的权限没有复制过来。@endif</span>
            </div>
        @endif

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">
            <x-admin.card title="基本信息">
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
            </x-admin.card>

            <x-admin.card title="权限" :description="$readonly ? '每行一个模块，勾选的是这个角色拥有的权限。' : '每行一个模块。勾选新增、编辑、删除或特殊操作时会自动带上「查看」；取消「查看」会清空这一行。'">
                @if ($permissionError = $errors->first('permissions') ?: $errors->first('permissions.*'))
                    <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-[13px] font-semibold text-rose-700" role="alert">{{ $permissionError }}</p>
                @endif
                <x-admin.permission-matrix :selected="old('permissions', $selected)" :readonly="$readonly" :grantable="$grantable" :presets="$presets" />
            </x-admin.card>

            @unless ($readonly)
                <div class="flex justify-end gap-2">
                    <a href="{{ route('admin.roles.index') }}" class="adm-btn adm-btn-secondary">取消</a>
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '创建角色' }}</button>
                </div>
            @endunless
        </fieldset>
    </form>
</x-layouts.admin>
