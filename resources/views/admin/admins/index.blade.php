@use('App\Enums\AdminRole')
<x-layouts.admin title="管理员账号">
    <div class="w-full space-y-6">
        <x-admin.page-header title="管理员账号" description="后台员工账号和角色。角色决定能看到哪些菜单、能做哪些操作。">
            <x-slot:actions>
                @can('create', App\Models\Admin::class)
                    <a href="{{ route('admin.admins.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="user-plus" class="h-4 w-4" /> 添加管理员</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.filter-bar placeholder="搜索姓名或邮箱…" :filters="['role']">
            <select name="role" class="adm-input w-auto min-w-[180px]" onchange="this.form.submit()" aria-label="角色">
                <option value="">全部角色</option>
                @foreach (AdminRole::cases() as $role)
                    <option value="{{ $role->value }}" @selected(request('role') === $role->value)>{{ $role->getLabel() }}</option>
                @endforeach
            </select>
        </x-admin.filter-bar>

        <x-admin.table :paginator="$admins" empty="没有符合条件的管理员">
            <x-slot:head>
                <th><x-admin.sort-link column="name" label="管理员" :current="$sort" /></th>
                <th>角色</th>
                <th>两步验证</th>
                <th>状态</th>
                <th><x-admin.sort-link column="created" label="创建时间" :current="$sort" /></th>
                <th class="w-24 text-right">操作</th>
            </x-slot:head>
            @foreach ($admins as $account)
                <tr>
                    <td>
                        <a href="{{ route('admin.admins.edit', $account) }}" class="flex items-center gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-sky-400 to-indigo-500 text-xs font-extrabold text-white">{{ mb_strtoupper(mb_substr($account->name, 0, 1)) }}</span>
                            <span>
                                <span class="block font-bold text-slate-800 hover:text-sky-700">{{ $account->name }} @if ($account->is(auth('admin')->user()))<span class="text-[11px] font-semibold text-slate-400">（你）</span>@endif</span>
                                <span class="block text-[11px] text-slate-400">{{ $account->email }}</span>
                            </span>
                        </a>
                    </td>
                    <td><x-admin.badge :color="$account->role->getColor()">{{ $account->role->getLabel() }}</x-admin.badge></td>
                    <td>
                        @if ($account->hasTwoFactorEnabled())
                            <x-admin.badge color="success">已开启</x-admin.badge>
                        @else
                            <x-admin.badge color="warning">未开启</x-admin.badge>
                        @endif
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
                            <a href="{{ route('admin.admins.edit', $account) }}" class="adm-icon-btn" title="编辑" aria-label="编辑"><x-admin.icon name="pencil" class="h-4 w-4" /></a>
                            @can('delete', $account)
                                <x-admin.delete-button :action="route('admin.admins.destroy', $account)" title="删除管理员" :message="'删除 '.$account->email.' 后，这个账号无法再登录后台。'" />
                            @endcan
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    </div>
</x-layouts.admin>
