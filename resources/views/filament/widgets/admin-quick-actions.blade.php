<x-filament-widgets::widget>
    <div class="space-y-3">
        <div class="flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-900">快捷操作</h3>
            <span class="text-xs text-slate-400">常用高频入口</span>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <a
                href="{{ \App\Filament\Resources\Products\ProductResource::getUrl('create') }}"
                class="group flex items-center justify-between rounded-2xl bg-slate-900 p-5 text-white shadow-sm transition hover:bg-slate-800"
            >
                <div>
                    <div class="text-xs font-bold uppercase tracking-wider text-sky-400">CATALOG</div>
                    <div class="mt-1 text-base font-bold">发布新商品</div>
                    <div class="mt-1 text-xs text-slate-300">录入中英双语商品与多图规格</div>
                </div>
                <span class="text-lg text-sky-300 transition group-hover:translate-x-1">→</span>
            </a>

            <a
                href="{{ \App\Filament\Pages\FileManager::getUrl() }}"
                class="group flex items-center justify-between rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm transition hover:border-sky-300 hover:shadow-md"
            >
                <div>
                    <div class="text-xs font-bold uppercase tracking-wider text-sky-600">MEDIA ASSETS</div>
                    <div class="mt-1 text-base font-bold text-slate-900">媒体资产中心</div>
                    <div class="mt-1 text-xs text-slate-500">管理目录树、批量上传与图库预览</div>
                </div>
                <span class="text-lg text-slate-400 transition group-hover:translate-x-1 group-hover:text-sky-600">→</span>
            </a>

            <a
                href="{{ \App\Filament\Resources\Orders\OrderResource::getUrl('index') }}"
                class="group flex items-center justify-between rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm transition hover:border-sky-300 hover:shadow-md"
            >
                <div>
                    <div class="text-xs font-bold uppercase tracking-wider text-emerald-600">FULFILLMENT</div>
                    <div class="mt-1 text-base font-bold text-slate-900">处理待发货订单</div>
                    <div class="mt-1 text-xs text-slate-500">查看客户地址、物流单号与状态流转</div>
                </div>
                <span class="text-lg text-slate-400 transition group-hover:translate-x-1 group-hover:text-emerald-600">→</span>
            </a>
        </div>
    </div>
</x-filament-widgets::widget>
