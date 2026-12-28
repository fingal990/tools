<x-filament-widgets::widget>
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-slate-900 to-sky-900 p-6 text-white shadow-xl sm:p-8">
        <div class="pointer-events-none absolute -right-12 -top-12 h-56 w-56 rounded-full bg-sky-500/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-16 left-1/3 h-56 w-56 rounded-full bg-indigo-500/20 blur-3xl"></div>

        <div class="relative flex flex-col justify-between gap-6 lg:flex-row lg:items-center">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-[0.2em] text-sky-300">
                    {{ $today }} · LED MALL CONSOLE
                </div>
                <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-white sm:text-3xl">
                    欢迎回来，{{ $adminName }}
                </h2>
                <p class="mt-2 text-sm text-slate-300">
                    当前共有 <span class="font-bold text-sky-300">{{ $activeProducts }}</span> 款在售商品，
                    <span class="font-bold text-amber-300">{{ $pendingOrders }}</span> 笔已付款订单等待发货处理。
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <a
                    href="{{ \App\Filament\Resources\Products\ProductResource::getUrl('create') }}"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-white px-4 py-2.5 text-xs font-bold text-slate-900 shadow-sm transition hover:bg-sky-50"
                >
                    <span>+ 添加新商品</span>
                </a>
                <a
                    href="{{ \App\Filament\Resources\Orders\OrderResource::getUrl('index') }}"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-white/10 px-4 py-2.5 text-xs font-bold text-white ring-1 ring-white/20 transition hover:bg-white/20"
                >
                    <span>订单管理</span>
                </a>
                <a
                    href="{{ \App\Filament\Pages\StoreSettingsPage::getUrl() }}"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-white/10 px-4 py-2.5 text-xs font-bold text-white ring-1 ring-white/20 transition hover:bg-white/20"
                >
                    <span>店铺设置</span>
                </a>
                <a
                    href="{{ url('/') }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-white/10 px-4 py-2.5 text-xs font-bold text-sky-200 ring-1 ring-white/20 transition hover:bg-white/20"
                >
                    <span>访问前台 ↗</span>
                </a>
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
