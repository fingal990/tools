{{-- 个人资料与安全：资料、密码、两步验证是三个独立的表单，各自在面板底部保存，不用底部保存栏。 --}}
<x-layouts.admin title="个人资料与安全">
    <div class="w-full space-y-6">
        <x-admin.page-header title="个人资料与安全" description="修改姓名、登录邮箱和密码，管理两步验证，请假时暂停接单。" />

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

        <x-admin.settings-panel title="基本资料" description="下次登录后台时用这里的登录邮箱。">
            <form method="POST" action="{{ route('admin.profile.update') }}" class="space-y-5">
                @csrf
                @method('PUT')
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-admin.input name="name" label="姓名" :value="$admin->name" required maxlength="255" />
                    <x-admin.input name="email" label="登录邮箱" type="email" :value="$admin->email" required maxlength="255" />
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-5">
                    <p class="text-xs text-slate-400">角色：{{ $admin->role->name }}（由超级管理员在“员工与权限”里分配）</p>
                    <button type="submit" class="adm-btn adm-btn-primary ml-auto">保存资料</button>
                </div>
            </form>
        </x-admin.settings-panel>

        <x-admin.settings-panel title="接收新线索" description="前台的新询盘和顾客第一次提交的报价单，在打开了「接收新线索」的同事之间轮流分配。">
            <x-slot:actions>
                @if (! $admin->receives_leads)
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-500 ring-1 ring-slate-200">没有接收</span>
                @elseif ($admin->leads_paused)
                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-700 ring-1 ring-amber-100">已暂停</span>
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 ring-1 ring-emerald-100">
                        <x-admin.icon name="check-circle" class="h-3.5 w-3.5" /> 正在接单
                    </span>
                @endif
            </x-slot:actions>
            @if ($admin->receives_leads)
                <form method="POST" action="{{ route('admin.profile.leads') }}" class="space-y-5">
                    @csrf
                    @method('PUT')
                    <x-admin.switch name="leads_paused" label="暂停接单（请假）" en="Pause leads" :checked="(bool) $admin->leads_paused"
                                    hint="打开后暂时不会分到新询盘和报价单，已经分给你的不变。回来上班后记得关掉。" />
                    <div class="flex justify-end border-t border-slate-100 pt-5">
                        <button type="submit" class="adm-btn adm-btn-primary">保存</button>
                    </div>
                </form>
            @else
                {{-- 两句话之间不能有换行，否则「。」后面多一个空格 --}}
                <p class="text-sm text-slate-600">
                    你的账号没有打开「接收新线索」，不会自动分到新询盘和报价单。@can('update', $admin)需要接单时，到 <a href="{{ route('admin.admins.edit', $admin) }}" class="font-semibold text-sky-700 hover:underline">管理员账号 → 编辑自己的账号</a> 里打开「接收新线索」。@else需要接单时，请能管理员工账号的同事在「管理员账号」里为你打开。@endcan
                </p>
            @endif
        </x-admin.settings-panel>
        <x-admin.settings-panel title="修改密码" description="修改后，其他设备上的登录会自动退出。">
            <form method="POST" action="{{ route('admin.profile.password') }}" class="space-y-5">
                @csrf
                @method('PUT')
                <div class="grid gap-5 sm:grid-cols-3">
                    <x-admin.input name="current_password" label="当前密码" type="password" required autocomplete="current-password" />
                    <x-admin.input name="password" label="新密码" type="password" required autocomplete="new-password" hint="至少 8 位，包含字母和数字。" />
                    <x-admin.input name="password_confirmation" label="再次输入新密码" type="password" required autocomplete="new-password" />
                </div>
                <div class="flex justify-end border-t border-slate-100 pt-5">
                    <button type="submit" class="adm-btn adm-btn-primary">修改密码</button>
                </div>
            </form>
        </x-admin.settings-panel>

        <x-admin.settings-panel title="两步验证" description="登录时除了密码，还需要输入手机验证器 App 里的验证码。">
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
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600">
                    <span>验证器 App 绑定于 {{ $admin->two_factor_confirmed_at->format('Y-m-d H:i') }}，剩余恢复码 <strong class="text-slate-900">{{ $recoveryCodesLeft }}</strong> 个。</span>
                    <a href="{{ route('admin.two-factor.setup') }}" class="adm-btn adm-btn-secondary adm-btn-sm">
                        <x-admin.icon name="phone" class="h-3.5 w-3.5" /> 更换手机 / 重新绑定
                    </a>
                </div>

                {{-- 两个按钮共用一个密码框；点了哪个按钮，确认框就问哪件事 --}}
                <form method="POST" action="{{ route('admin.two-factor.recovery-codes.regenerate') }}" class="space-y-5"
                      x-data="{ disabling: false }"
                      x-confirm="disabling
                          ? { title: '关闭两步验证', message: '关闭后，登录时只需要输入密码。', danger: true, confirmText: '关闭两步验证' }
                          : { title: '重新生成恢复码', message: '旧的恢复码会全部失效，下一页显示新的恢复码，请保存好。', confirmText: '重新生成' }">
                    @csrf
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="current_password" label="当前密码" type="password" required bag="twoFactor" autocomplete="current-password" id="two-factor-password"
                                       hint="重新生成恢复码或关闭两步验证前，先输入你的登录密码。" />
                    </div>
                    {{-- 「重新生成恢复码」在源码里排第一：在密码框里按回车时提交的是它，不是关闭两步验证 --}}
                    <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5">
                        <button type="submit" class="adm-btn adm-btn-secondary order-last ml-auto" @click="disabling = false">
                            <x-admin.icon name="refresh" class="h-4 w-4" /> 重新生成恢复码
                        </button>
                        @unless ($mfaRequired)
                            <button type="submit" class="adm-btn adm-btn-ghost text-rose-600 hover:bg-rose-50" formaction="{{ route('admin.two-factor.destroy') }}" name="_method" value="DELETE"
                                    @click="disabling = true">关闭两步验证</button>
                        @endunless
                        <p class="text-[11px] text-slate-400">重新生成后，旧的恢复码全部失效。@if ($mfaRequired) 本店要求开启两步验证，不能关闭。@endif</p>
                    </div>
                </form>
            @else
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <p class="text-sm text-slate-600">建议所有管理员开启两步验证。密码泄露时，别人也无法登录你的账号。</p>
                    <a href="{{ route('admin.two-factor.setup') }}" class="adm-btn adm-btn-primary ml-auto">
                        <x-admin.icon name="shield" class="h-4 w-4" /> 开启两步验证
                    </a>
                </div>
            @endif
        </x-admin.settings-panel>
    </div>
</x-layouts.admin>
