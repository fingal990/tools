@php
    $editing = $account->exists;
    $self = $editing && $account->is(auth('admin')->user());
    $role = (string) old('role_id', $account->role_id);
@endphp
<x-layouts.admin :title="$editing ? '编辑管理员' : '添加管理员'">
    <form method="POST" action="{{ $editing ? route('admin.admins.update', $account) : route('admin.admins.store') }}" class="mx-auto w-full max-w-4xl space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <x-admin.page-header :title="$editing ? '编辑管理员：'.$account->name : '添加管理员'" :back="route('admin.admins.index')">
            <x-slot:actions>
                <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '添加管理员' }}</button>
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.card title="账号信息">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="name" label="姓名" :value="$account->name" required maxlength="255" />
                <x-admin.input name="email" label="登录邮箱" type="email" :value="$account->email" required maxlength="255" />
                <x-admin.input name="password" label="{{ $editing ? '新密码' : '初始密码' }}" type="password" autocomplete="new-password" :required="! $editing"
                               :hint="$editing ? '留空表示不修改。' : '至少 8 位，包含字母和数字。请通过安全的方式告诉对方，并提醒登录后修改。'" />
                <x-admin.input name="password_confirmation" label="再次输入密码" type="password" autocomplete="new-password" :required="! $editing" />
            </div>
        </x-admin.card>

        <x-admin.card title="角色与状态" :description="$self ? '不能修改自己的角色和启用状态，以免把自己锁在后台外面。' : null">
            <x-admin.field name="role_id" label="角色" required>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (App\Models\Role::query()->orderBy('id')->get() as $case)
                        <label @class(['flex items-start gap-3 rounded-xl border p-4 transition', 'cursor-pointer hover:border-slate-300' => ! $self, 'cursor-not-allowed opacity-60' => $self,
                                       'border-sky-400 bg-sky-50/60 ring-2 ring-sky-100' => $role === (string) $case->id, 'border-slate-200' => $role !== (string) $case->id])>
                            <input type="radio" name="role_id" value="{{ $case->id }}" class="mt-0.5" @checked($role === (string) $case->id) @disabled($self)
                                   onchange="this.closest('.grid').querySelectorAll('label').forEach(l => l.classList.remove('border-sky-400','bg-sky-50/60','ring-2','ring-sky-100')); this.closest('label').classList.add('border-sky-400','bg-sky-50/60','ring-2','ring-sky-100')">
                            <span>
                                <span class="block text-[13px] font-bold text-slate-800">{{ $case->name }}</span>
                                <span class="mt-0.5 block text-[11px] leading-relaxed text-slate-500">{{ $case->description }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @if ($self)
                    <input type="hidden" name="role_id" value="{{ $account->role_id }}">
                @endif
            </x-admin.field>
            <div class="mt-5">
                @if ($self)
                    <input type="hidden" name="is_active" value="1">
                @endif
                <x-admin.switch name="is_active" label="启用账号" hint="停用后无法登录，已登录的会话也会失效。" :checked="(bool) $account->is_active" :disabled="$self" />
            </div>
        </x-admin.card>

        @if ($editing)
            <x-admin.card title="两步验证">
                <p class="text-[13px] text-slate-600">
                    @if ($account->hasTwoFactorEnabled())
                        已于 {{ $account->two_factor_confirmed_at->format('Y-m-d H:i') }} 绑定验证器 App。
                    @else
                        还没有绑定验证器 App。{{ config('shop.admin_require_mfa') ? '下次登录时会要求绑定。' : '' }}
                    @endif
                    每个人在自己的“个人资料与安全”里管理两步验证。
                </p>
            </x-admin.card>
        @endif
    </form>
</x-layouts.admin>
