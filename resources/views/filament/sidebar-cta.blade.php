<div class="mb-3 px-1">
    <a
        href="{{ \App\Filament\Resources\Products\ProductResource::getUrl('create') }}"
        class="flex w-full items-center justify-between rounded-xl bg-gradient-to-r from-sky-500 to-sky-600 px-3.5 py-2.5 text-[13px] font-bold text-white shadow-lg shadow-sky-900/40 transition hover:from-sky-400 hover:to-sky-500"
    >
        <span class="flex items-center gap-2">
            <x-heroicon-o-plus class="h-4 w-4 stroke-[2.5]" />
            <span>添加新商品</span>
        </span>
        <kbd class="rounded bg-white/20 px-1.5 py-0.5 font-mono text-[10px] font-bold text-white">N</kbd>
    </a>
</div>
