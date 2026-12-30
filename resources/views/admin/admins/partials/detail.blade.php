{{-- 员工详情弹窗：账号信息、上次登录和实际拥有的权限。打开：$dispatch('open-modal', 'admin-{id}') --}}
@php
    $me = auth('admin')->user();
    $granted = $account->is_active && $account->role ? $account->role->grantedPermissions() : [];
    $rows = [
        ['登录邮箱', e($account->email)],
        ['角色', e($account->role?->name ?? '未分配')],
        ['状态', $account->is_active ? '启用' : '已停用'],
        ['两步验证', $account->hasTwoFactorEnabled() ? '已开启（'.$account->two_factor_confirmed_at->format('Y-m-d').' 绑定）' : '未开启'],
        ['创建时间', $account->created_at?->format('Y-m-d H:i') ?? '—'],
        ['上次登录', $account->last_login_at ? $account->last_login_at->format('Y-m-d H:i').'（'.$account->last_login_at->diffForHumans().'）' : '从未登录'],
        ['登录 IP', $account->last_login_ip ? '<span class="font-mono">'.e($account->last_login_ip).'</span>' : '—'],
        ['登录设备', e($account->lastLoginDevice() ?? '—')],
    ];
@endphp
<x-admin.modal :name="'admin-'.$account->id" title="员工详情" width="max-w-3xl"
               :show="$errors->getBag('resetTwoFactor')->any() && (string) old('_account') === (string) $account->id">
    <div class="flex flex-wrap items-center gap-4">
        @include('admin.admins.partials.avatar', ['account' => $account, 'size' => 'h-14 w-14 text-lg'])
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-base font-extrabold text-slate-900">{{ $account->name }}</span>
                @if ($account->is($me))
                    <span class="text-[11px] font-semibold text-slate-400">（你）</span>
                @endif
                @if ($account->role)
                    <x-admin.badge :color="$account->role->color">{{ $account->role->name }}</x-admin.badge>
                @endif
                @if ($account->is_active)
                    <x-admin.badge color="success">启用</x-admin.badge>
                @else
                    <x-admin.badge>已停用</x-admin.badge>
                @endif
            </div>
            <div class="mt-0.5 truncate text-xs text-slate-500">{{ $account->email }}</div>
        </div>
    </div>

    <dl class="mt-5 grid gap-x-6 gap-y-3 rounded-xl bg-slate-50 p-4 text-[13px] sm:grid-cols-2">
        @foreach ($rows as [$label, $value])
            <div class="flex justify-between gap-4 sm:block">
                <dt class="text-[11px] font-bold text-slate-400">{{ $label }}</dt>
                <dd class="mt-0.5 text-right font-semibold text-slate-700 sm:text-left">{!! $value !!}</dd>
            </div>
        @endforeach
    </dl>

    <div class="mt-5">
        <div class="mb-3 flex items-center justify-between">
            <h4 class="text-[13px] font-extrabold text-slate-900">实际权限</h4>
            <span class="text-xs text-slate-500"><strong class="font-mono text-slate-700">{{ count($granted) }}</strong> / {{ count(App\Enums\AdminPermission::cases()) }} 项</span>
        </div>
        @if (! $account->is_active)
            <p class="rounded-xl border border-slate-200 px-4 py-3 text-[13px] text-slate-500">账号已停用，现在没有任何权限，也不能登录。</p>
        @else
            <x-admin.permission-summary :granted="$granted" columns="sm:grid-cols-2" />
        @endif
    </div>

    @if ($account->hasTwoFactorEnabled() && $me->can('resetTwoFactor', $account))
        <div class="mt-5 rounded-xl border border-rose-200 bg-rose-50/40 p-4">
            <h4 class="mb-2 text-[13px] font-extrabold text-slate-900">重置两步验证</h4>
            @include('admin.admins.partials.reset-two-factor-form', ['account' => $account])
            @include('admin.admins.partials.reset-two-factor', ['account' => $account])
        </div>
    @endif

    <x-slot:footer>
        <button type="button" class="adm-btn adm-btn-secondary" @click="$dispatch('close-modal', 'admin-{{ $account->id }}')">关闭</button>
        @if ($me->can('viewAny', App\Models\Role::class) && $account->role)
            <a href="{{ route('admin.roles.edit', $account->role) }}" class="adm-btn adm-btn-secondary"><x-admin.icon name="shield" class="h-4 w-4" /> 查看角色</a>
        @endif
        @can('update', $account)
            <a href="{{ route('admin.admins.edit', $account) }}" class="adm-btn adm-btn-primary"><x-admin.icon name="pencil" class="h-4 w-4" /> 编辑账号</a>
        @endcan
    </x-slot:footer>
</x-admin.modal>
