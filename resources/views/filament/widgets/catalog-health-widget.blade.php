<x-filament-widgets::widget>
    <div class="grid gap-5 lg:grid-cols-2">
        {{-- 左侧：商品库健康度 --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">商品库健康度</h3>
                    <p class="text-xs text-slate-400">共 {{ $totalProducts }} 款商品的数据完整度与库存状态</p>
                </div>
                <a href="{{ \App\Filament\Resources\Products\ProductResource::getUrl('index') }}" class="text-xs font-semibold text-sky-600 hover:underline">
                    管理商品 →
                </a>
            </div>

            <div class="space-y-3.5">
                @foreach ($checks as $check)
                    <div>
                        <div class="mb-1 flex items-center justify-between text-xs">
                            <span class="font-medium text-slate-700">{{ $check['label'] }}</span>
                            <span class="flex items-center gap-1.5 font-bold text-slate-900">
                                <span>{{ $check['count'] }} / {{ $check['total'] }}</span>
                                <span @class([
                                    'rounded-full px-1.5 py-0.5 text-[10px]',
                                    'bg-emerald-50 text-emerald-700' => $check['pct'] >= 80,
                                    'bg-amber-50 text-amber-700' => $check['pct'] < 80,
                                ])>
                                    {{ $check['pct'] }}%
                                </span>
                            </span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full {{ $check['color'] }} transition-all" style="width: {{ $check['pct'] }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- 右侧：各分类商品数量分布 --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">各分类商品分布</h3>
                    <p class="text-xs text-slate-400">按商品数量排序的热门目录</p>
                </div>
                <a href="{{ \App\Filament\Resources\Categories\CategoryResource::getUrl('index') }}" class="text-xs font-semibold text-sky-600 hover:underline">
                    分类管理 →
                </a>
            </div>

            <div class="space-y-2.5">
                @forelse ($categories as $category)
                    @php($barPct = (int) round(($category->products_count / $maxCatCount) * 100))
                    <div class="flex items-center gap-3 text-xs">
                        <span class="w-28 shrink-0 truncate font-semibold text-slate-700" title="{{ $category->name_zh ?: $category->name }}">
                            {{ $category->name_zh ?: $category->name }}
                        </span>
                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full bg-sky-500" style="width: {{ $barPct }}%"></div>
                        </div>
                        <span class="w-10 shrink-0 text-right font-mono font-bold text-slate-900">{{ $category->products_count }}</span>
                    </div>
                @empty
                    <p class="py-6 text-center text-xs text-slate-400">暂无分类数据</p>
                @endforelse
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
