<x-layouts.admin title="个人资料与安全">
    <div class="mx-auto w-full max-w-4xl space-y-6">
        <x-admin.page-header title="个人资料与安全" description="修改姓名、登录邮箱和密码，管理两步验证。" />

        @if ($admin->last_login_at)
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-2xl border border-slate-200 bg-white px-5 py-3 text-[13px] text-slate-600">
                <x-admin.icon name="clock" class="h-4 w-4 shrink-0 text-slate-400" />
                <span>上次登录：<strong class="text-slate-800" title="{{ $admin->last_login_at->format('Y-m-d H:i:s') }}">{{ $admin->last_login_at->format('Y-m-d H:i') }}</strong>
                    @if ($admin->last_login_ip) · <span class="font-mono">{{ $admin->last_login_ip }}</span>@endif
                    @if ($admin->lastLoginDevice()) · {{ $admin->lastLoginDevice() }}@endif
                </span>
                <span class="text-xs text-slate-400">如果不是你本人登录，请立即修改密码并开启两步验证。</span>
            </div>
        @endif

        <x-admin.card title="基本资料">
            <form method="POST" action="{{ route('admin.profile.update') }}" class="grid gap-5 sm:grid-cols-2">
                @csrf
                @method('PUT')
                <x-admin.input name="name" label="姓名" :value="$admin->name" required maxlength="255" />
                <x-admin.input name="email" label="登录邮箱" type="email" :value="$admin->email" required maxlength="255" />
                <div class="flex items-center justify-between gap-3 sm:col-span-2">
                    <p class="text-xs text-slate-400">角色：{{ $admin->role->name }}（由超级管理员在“员工与权限”里分配）</p>
                    <button type="submit" class="adm-btn adm-btn-primary">保存资料</button>
                </div>
            </form>
        </x-admin.card>

        <x-admin.card title="修改密码" description="修改后，其他设备上的登录会自动退出。">
            <form method="POST" action="{{ route('admin.profile.password') }}" class="grid gap-5 sm:grid-cols-3">
                @csrf
                @method('PUT')
                <x-admin.input name="current_password" label="当前密码" type="password" required autocomplete="current-password" />
                <x-admin.input name="password" label="新密码" type="password" required autocomplete="new-password" hint="至少 8 位，包含字母和数字。" />
                <x-admin.input name="password_confirmation" label="再次输入新密码" type="password" required autocomplete="new-password" />
                <div class="flex justify-end sm:col-span-3">
                    <button type="submit" class="adm-btn adm-btn-dark">修改密码</button>
                </div>
            </form>
        </x-admin.card>

        <x-admin.card title="两步验证" description="登录时除了密码，还需要输入手机验证器 App 里的验证码。">
            <x-slot:actions>
                @if ($admin->hasTwoFactorEnabled())
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 ring-1 ring-emerald-100">
                        <x-admin.icon name="check-circle" class="h-3.5 w-3.5" /> 已开启
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-700 ring-1 ring-amber-100">未开启</span>
                @endif
            </x-slot:actions>

            @if ($admin->hasTwoFactorEnabled())
                <div class="space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50 px-4 py-3 text-xs text-slate-600">
                        <span>验证器 App 绑定于 {{ $admin->two_factor_confirmed_at->format('Y-m-d H:i') }}，剩余恢复码 <strong class="text-slate-900">{{ $recoveryCodesLeft }}</strong> 个。</span>
                        <a href="{{ route('admin.two-factor.setup') }}" class="adm-btn adm-btn-secondary adm-btn-sm">
                            <x-admin.icon name="phone" class="h-3.5 w-3.5" /> 更换手机 / 重新绑定
                        </a>
                    </div>

                    <form method="POST" action="{{ route('admin.two-factor.recovery-codes.regenerate') }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <x-admin.input name="current_password" label="当前密码" type="password" required bag="twoFactor" wrapper-class="min-w-[220px] flex-1" />
                        <button type="submit" class="adm-btn adm-btn-secondary">重新生成恢复码</button>
                        @unless ($mfaRequired)
                            <button type="submit" class="adm-btn adm-btn-danger" formaction="{{ route('admin.two-factor.destroy') }}" name="_method" value="DELETE">关闭两步验证</button>
                        @endunless
                    </form>
                    <p class="text-[11px] text-slate-400">重新生成后，旧的恢复码全部失效。@if ($mfaRequired) 本店要求开启两步验证，不能关闭。@endif</p>
                </div>
            @else
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <p class="text-sm text-slate-600">建议所有管理员开启两步验证。密码泄露时，别人也无法登录你的账号。</p>
                    <a href="{{ route('admin.two-factor.setup') }}" class="adm-btn adm-btn-primary">
                        <x-admin.icon name="shield" class="h-4 w-4" /> 开启两步验证
                    </a>
                </div>
            @endif
        </x-admin.card>
    </div>
</x-layouts.admin>
