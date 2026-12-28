<x-layouts.admin title="仪表盘">
    <div class="flex w-full flex-1 flex-col space-y-6">
        <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-slate-900 to-sky-900 p-7 text-white shadow-xl sm:p-9">
            <div class="absolute -top-16 -right-16 h-72 w-72 rounded-full bg-sky-500/20 blur-3xl"></div>
            <div class="absolute right-24 bottom-0 h-48 w-48 rounded-full bg-indigo-500/20 blur-3xl"></div>
            <div class="relative">
                <div class="mb-2 text-[11px] font-bold tracking-[.2em] text-sky-300 uppercase">{{ now()->format('Y-m-d') }}</div>
                <h2 class="text-2xl font-extrabold tracking-tight sm:text-3xl">欢迎回来，{{ $admin->name }}</h2>
                <p class="mt-1.5 max-w-xl text-sm text-slate-300">新后台正在逐个模块上线，左侧菜单会随之出现。</p>
            </div>
        </div>
    </div>
</x-layouts.admin>
