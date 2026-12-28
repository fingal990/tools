<x-layouts.admin-auth title="两步验证">
    <x-slot:headerActions>
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="text-xs font-semibold text-slate-400 transition hover:text-white">退出登录</button>
        </form>
    </x-slot:headerActions>

    <div x-data="{ recovery: @js($errors->has('recovery_code')) }">
        <form method="POST" action="{{ route('admin.two-factor.challenge.store') }}" class="space-y-5" x-show="!recovery">
            @csrf
            <p class="text-sm text-slate-300">打开手机上的验证器 App，输入 {{ config('app.name') }} 的 6 位验证码。</p>
            <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus
                   placeholder="000000" aria-label="验证码"
                   class="w-full rounded-xl border border-slate-700/80 bg-slate-900/80 px-4 py-3 text-center font-mono text-2xl tracking-[.5em] text-white placeholder-slate-600 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/30 focus:outline-none">
            <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-sky-600/30 transition hover:from-sky-400 hover:to-indigo-500">验证并进入后台</button>
            <button type="button" @click="recovery = true" class="w-full text-center text-xs font-semibold text-slate-400 hover:text-white">手机不在身边？使用恢复码</button>
        </form>

        <form method="POST" action="{{ route('admin.two-factor.challenge.store') }}" class="space-y-5" x-show="recovery" x-cloak>
            @csrf
            <p class="text-sm text-slate-300">输入绑定验证器时保存的一个恢复码。每个恢复码只能用一次。</p>
            <input type="text" name="recovery_code" autocomplete="off" placeholder="xxxxx-xxxxx" aria-label="恢复码"
                   class="w-full rounded-xl border border-slate-700/80 bg-slate-900/80 px-4 py-3 text-center font-mono text-lg text-white placeholder-slate-600 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/30 focus:outline-none">
            <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-sky-600/30 transition hover:from-sky-400 hover:to-indigo-500">使用恢复码登录</button>
            <button type="button" @click="recovery = false" class="w-full text-center text-xs font-semibold text-slate-400 hover:text-white">改用验证码</button>
        </form>
    </div>
</x-layouts.admin-auth>
