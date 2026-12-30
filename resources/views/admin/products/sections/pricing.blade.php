{{-- 商品表单区块：价格、阶梯价、限时折扣。 --}}
@php($datetime = fn ($value) => $value?->format('Y-m-d\TH:i'))
<x-admin.card id="pricing" class="adm-section" title="价格与促销">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-admin.money name="price" label="销售价格" :value="$product->price" required />
        <x-admin.money name="compare_at_price" label="划线原价" :value="$product->compare_at_price" hint="高于销售价时，前台显示划线价。" />
    </div>
    <div class="mt-6">
        <div class="adm-label">阶梯价格 <span class="font-normal text-slate-400">— 买到起订数量及以上时按这个单价，购物车、结算和报价器都生效；规格有单独价格时不使用阶梯价</span></div>
        <x-admin.repeater name="tiers" :rows="$tierRows" :blank="['id' => null, 'min_quantity' => '', 'price' => '']" add-label="添加阶梯" :max="20"
                          title="row.min_quantity ? `${row.min_quantity} 件起` : '新阶梯'" empty="没有阶梯价，所有数量都按销售价格。">
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="adm-label">起订数量 <span class="text-rose-500">*</span></label>
                    <input type="number" min="1" class="adm-input" :name="field(index, 'min_quantity')" x-model="row.min_quantity" placeholder="10">
                    <p class="adm-error" x-show="error(index, 'min_quantity')" x-text="error(index, 'min_quantity')"></p>
                </div>
                <div>
                    <label class="adm-label">单价 <span class="text-rose-500">*</span></label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-[13px] font-semibold text-slate-400">$</span>
                        <input type="number" min="0" step="0.01" class="adm-input pl-7" :name="field(index, 'price')" x-model="row.price" placeholder="149.00">
                    </div>
                    <p class="adm-error" x-show="error(index, 'price')" x-text="error(index, 'price')"></p>
                </div>
            </div>
        </x-admin.repeater>
    </div>
    <div class="mt-6 rounded-xl border border-slate-100 bg-slate-50/60 p-4">
        <div class="mb-3 text-[13px] font-bold text-slate-700">限时折扣 <span class="font-normal text-slate-400">— 对商品和所有规格统一打折，留空表示不打折</span></div>
        <div class="grid gap-5 sm:grid-cols-3">
            <x-admin.input name="sale_percent" label="折扣比例" type="number" min="1" max="90" :value="$product->sale_percent" suffix="% off" />
            <x-admin.input name="sale_starts_at" label="开始时间" type="datetime-local" :value="$datetime($product->sale_starts_at)" hint="留空表示立即开始。" />
            <x-admin.input name="sale_ends_at" label="结束时间" type="datetime-local" :value="$datetime($product->sale_ends_at)" hint="留空表示一直有效。" />
        </div>
    </div>
</x-admin.card>
