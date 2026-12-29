@php
    $me = auth('admin')->user();
@endphp
<x-layouts.admin title="管理员账号">
    <div class="w-full space-y-6">
        <x-admin.page-header title="员工与权限" description="后台员工账号。每个账号属于一个角色，角色决定能看到哪些菜单、能做哪些操作。">
            <x-slot:actions>
                @can('create', App\Models\Admin::class)
                    <a href="{{ route('admin.admins.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="user-plus" class="h-4 w-4" /> 添加员工账号</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        @include('admin.admins.partials.header', ['active' => 'admins'])

        <x-admin.filter-bar placeholder="搜索姓名或邮箱…" :filters="['role', 'status', 'mfa']">
            <select name="role" class="adm-input w-auto min-w-[150px]" onchange="this.form.submit()" aria-label="角色">
                <option value="">全部角色</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->id }}" @selected(request('role') === (string) $role->id)>{{ $role->name }}</option>
                @endforeach
            </select>
            <select name="status" class="adm-input w-auto" onchange="this.form.submit()" aria-label="状态">
                <option value="">全部状态</option>
                <option value="active" @selected(request('status') === 'active')>启用</option>
                <option value="inactive" @selected(request('status') === 'inactive')>已停用</option>
            </select>
            <select name="mfa" class="adm-input w-auto" onchange="this.form.submit()" aria-label="两步验证">
                <option value="">两步验证：全部</option>
                <option value="on" @selected(request('mfa') === 'on')>已开启</option>
                <option value="off" @selected(request('mfa') === 'off')>未开启</option>
            </select>
        </x-admin.filter-bar>

        <x-admin.table :paginator="$admins" empty="没有符合条件的管理员">
            <x-slot:head>
                <th><x-admin.sort-link column="name" label="员工" :current="$sort" /></th>
                <th>角色</th>
                <th>两步验证</th>
                <th><x-admin.sort-link column="login" label="上次登录" :current="$sort" /></th>
                <th>状态</th>
                <th><x-admin.sort-link column="created" label="创建时间" :current="$sort" /></th>
                <th class="w-36 text-right">操作</th>
            </x-slot:head>
            @foreach ($admins as $account)
                @php
                    $isMe = $account->is($me);
                    $canEdit = $me->can('update', $account);
                @endphp
                <tr>
                    <td>
                        <button type="button" class="flex items-center gap-3 text-left" @click="$dispatch('open-modal', 'admin-{{ $account->id }}')">
                            @include('admin.admins.partials.avatar', ['account' => $account, 'size' => 'h-9 w-9 text-xs'])
                            <span class="min-w-0">
                                <span class="block font-bold text-slate-800 hover:text-sky-700">{{ $account->name }} @if ($isMe)<span class="text-[11px] font-semibold text-slate-400">（你）</span>@endif</span>
                                <span class="block truncate text-[11px] text-slate-400">{{ $account->email }}</span>
                            </span>
                        </button>
                    </td>
                    <td>
                        @if ($account->role)
                            <x-admin.badge :color="$account->role->color">{{ $account->role->name }}</x-admin.badge>
                        @else
                            <x-admin.badge>未分配</x-admin.badge>
                        @endif
                    </td>
                    <td>
                        @if ($account->hasTwoFactorEnabled())
                            <x-admin.badge color="success"><x-admin.icon name="lock" class="h-3 w-3" /> 已开启</x-admin.badge>
                        @else
                            <x-admin.badge color="warning">未开启</x-admin.badge>
                        @endif
                    </td>
                    <td>
                        @include('admin.admins.partials.last-login', ['account' => $account])
                    </td>
                    <td>
                        @if ($account->is_active)
                            <x-admin.badge color="success">启用</x-admin.badge>
                        @else
                            <x-admin.badge>已停用</x-admin.badge>
                        @endif
                    </td>
                    <td class="text-slate-500">{{ $account->created_at?->format('Y-m-d') }}</td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <button type="button" class="adm-icon-btn" title="查看详情" aria-label="查看详情" @click="$dispatch('open-modal', 'admin-{{ $account->id }}')"><x-admin.icon name="eye" class="h-4 w-4" /></button>
                            @if ($canEdit)
                                <x-admin.edit-link :href="route('admin.admins.edit', $account)" />
                            @endif
                            @can('delete', $account)
                                <x-admin.delete-button :action="route('admin.admins.destroy', $account)" title="删除管理员" :message="'删除 '.$account->email.' 后，这个账号无法再登录后台。'" />
                            @endcan
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>

    @foreach ($admins as $account)
        @include('admin.admins.partials.detail', ['account' => $account])
    @endforeach
</x-layouts.admin>
