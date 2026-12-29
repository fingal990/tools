<x-layouts.admin-auth title="绑定验证器 App">
    <x-slot:headerActions>
        @if ($required && ! $admin->hasTwoFactorEnabled())
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit" class="text-xs font-semibold text-slate-400 transition hover:text-white">退出登录</button>
            </form>
        @else
            <a href="{{ route('admin.profile.edit') }}" class="text-xs font-semibold text-slate-400 transition hover:text-white">返回个人资料</a>
        @endif
    </x-slot:headerActions>

    <div class="space-y-5">
        @if ($required && ! $admin->hasTwoFactorEnabled())
            <p class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs font-semibold text-amber-200">本店要求所有管理员开启两步验证，绑定后才能进入后台。</p>
        @endif

        <ol class="space-y-2 text-sm text-slate-300">
            <li>1. 在手机上安装验证器 App（Google Authenticator、Microsoft Authenticator、Authy、1Password 等）。</li>
            <li>2. 用 App 扫描下面的二维码，或手动输入密钥。</li>
            <li>3. 输入 App 里显示的 6 位验证码完成绑定。</li>
        </ol>

        <div class="mx-auto w-fit rounded-2xl bg-white p-3">{!! $qrCode !!}</div>

        <div class="rounded-xl border border-white/10 bg-slate-900/60 px-4 py-3 text-center">
            <div class="text-[10px] font-bold tracking-wider text-slate-500 uppercase">手动输入密钥</div>
            <div class="mt-1 font-mono text-sm break-all text-sky-300 select-all">{{ trim(chunk_split($secret, 4, ' ')) }}</div>
        </div>

        <form method="POST" action="{{ route('admin.two-factor.setup.store') }}" class="space-y-4">
            @csrf
            <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus
                   placeholder="000000" aria-label="验证码"
                   class="w-full rounded-xl border border-slate-700/80 bg-slate-900/80 px-4 py-3 text-center font-mono text-2xl tracking-[.5em] text-white placeholder-slate-600 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/30 focus:outline-none">
            <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-sky-600/30 transition hover:from-sky-400 hover:to-indigo-500">
                {{ $admin->hasTwoFactorEnabled() ? '更换为这个验证器' : '完成绑定' }}
            </button>
        </form>
    </div>
</x-layouts.admin-auth>
