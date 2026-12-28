<x-layouts.admin-auth title="管理后台登录">
    <form method="POST" action="{{ route('admin.login.store') }}" class="space-y-5" x-data="{ showPassword: false, loading: false }" @submit="loading = true">
        @csrf
        @if ($prefillEmail !== '')
            <p class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-3.5 py-2 text-[11px] text-amber-200">本地开发环境：已自动填入 .env 里的测试账号（ADMIN_LOGIN_EMAIL / ADMIN_LOGIN_PASSWORD）。</p>
        @endif

        <div>
            <label for="email" class="mb-1.5 block text-xs font-bold tracking-wider text-slate-300">邮箱</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400"><x-admin.icon name="user" class="h-4 w-4" stroke="2" /></span>
                <input id="email" type="email" name="email" value="{{ old('email', $prefillEmail) }}" required autofocus autocomplete="username"
                       placeholder="请输入管理员邮箱"
                       class="w-full rounded-xl border border-slate-700/80 bg-slate-900/80 py-2.5 pr-4 pl-10 text-sm text-white placeholder-slate-500 transition focus:border-sky-500 focus:ring-2 focus:ring-sky-500/30 focus:outline-none">
            </div>
        </div>

        <div>
            <label for="password" class="mb-1.5 block text-xs font-bold tracking-wider text-slate-300">密码</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400"><x-admin.icon name="lock" class="h-4 w-4" stroke="2" /></span>
                <input id="password" :type="showPassword ? 'text' : 'password'" type="password" name="password" required autocomplete="current-password" @if ($prefillPassword !== '') value="{{ $prefillPassword }}" @endif
                       placeholder="请输入密码"
                       class="w-full rounded-xl border border-slate-700/80 bg-slate-900/80 py-2.5 pr-10 pl-10 text-sm text-white placeholder-slate-500 transition focus:border-sky-500 focus:ring-2 focus:ring-sky-500/30 focus:outline-none">
                <button type="button" @click="showPassword = !showPassword" class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 transition hover:text-slate-200" :aria-label="showPassword ? '隐藏密码' : '显示密码'">
                    <x-admin.icon name="eye" class="h-4 w-4" />
                </button>
            </div>
        </div>

        <label class="flex cursor-pointer items-center gap-2 text-xs text-slate-400 select-none">
            <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-slate-700 bg-slate-900">
            <span>在这台设备上保持登录</span>
        </label>

        <button type="submit" :disabled="loading"
                class="flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-sky-600/30 transition hover:from-sky-400 hover:to-indigo-500 disabled:opacity-60">
            <span x-text="loading ? '正在登录…' : '登录管理后台'">登录管理后台</span>
            <x-admin.icon name="arrow-right" class="h-4 w-4" stroke="2" />
        </button>
    </form>
</x-layouts.admin-auth>
