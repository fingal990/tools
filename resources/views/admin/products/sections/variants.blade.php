{{-- 商品表单区块：规格（尺寸、功率、颜色等）。 --}}
@php($zh = \App\Support\Locales::chineseEnabled())
@php($blankVariant = ['id' => null, 'name' => '', 'name_zh' => '', 'sku' => '', 'price' => '', 'quantity' => 0, 'options' => []])
<x-admin.card id="variants" class="adm-section" title="规格" description="可选。商品有不同尺寸、功率或颜色时添加，每个规格有自己的库存，价格留空时使用商品价格。">
    <x-admin.repeater name="variants" :rows="$variantRows" :blank="$blankVariant" add-label="添加规格" title="row.name_zh || row.name || '新规格'" empty="没有规格，按单一商品销售。">
        <div @class(['grid gap-4', 'md:grid-cols-5' => $zh, 'md:grid-cols-4' => ! $zh])>
            <div @if (! $zh) hidden @endif>
                <label class="adm-label">中文名称</label>
                <input type="text" class="adm-input" :name="field(index, 'name_zh')" x-model="row.name_zh" maxlength="255" placeholder="24V / 100W">
            </div>
            <div>
                <label class="adm-label">英文名称 <span class="text-rose-500">*</span></label>
                <input type="text" class="adm-input" :name="field(index, 'name')" x-model="row.name" maxlength="255" placeholder="Red / M">
                <p class="adm-error" x-show="error(index, 'name')" x-text="error(index, 'name')"></p>
            </div>
            <div>
                <label class="adm-label">SKU</label>
                <input type="text" class="adm-input font-mono" :name="field(index, 'sku')" x-model="row.sku" maxlength="64">
                <p class="adm-error" x-show="error(index, 'sku')" x-text="error(index, 'sku')"></p>
            </div>
            <div>
                <label class="adm-label">价格</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-[13px] font-semibold text-slate-400">$</span>
                    <input type="number" min="0" step="0.01" class="adm-input pl-7" :name="field(index, 'price')" x-model="row.price" placeholder="同商品价格">
                </div>
                <p class="adm-error" x-show="error(index, 'price')" x-text="error(index, 'price')"></p>
            </div>
            <div>
                <label class="adm-label">库存 <span class="text-rose-500">*</span></label>
                <input type="number" class="adm-input" :name="field(index, 'quantity')" x-model="row.quantity">
                <p class="adm-error" x-show="error(index, 'quantity')" x-text="error(index, 'quantity')"></p>
            </div>
        </div>
        <div class="mt-4">
            <div class="adm-label">规格属性 <span class="font-normal text-slate-400">— 例如 颜色 = 红色、尺码 = M</span></div>
            <div class="space-y-2">
                <template x-for="(option, o) in row.options" :key="o">
                    <div class="flex items-center gap-2">
                        <input type="text" class="adm-input" :name="`${field(index, 'options')}[${o}][key]`" x-model="option.key" maxlength="50" placeholder="属性名">
                        <span class="text-slate-300">=</span>
                        <input type="text" class="adm-input" :name="`${field(index, 'options')}[${o}][value]`" x-model="option.value" maxlength="100" placeholder="属性值">
                        <button type="button" class="adm-icon-btn is-danger shrink-0" @click="row.options.splice(o, 1)" aria-label="删除属性"><x-admin.icon name="x" class="h-4 w-4" /></button>
                    </div>
                </template>
                <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm text-sky-700" @click="row.options.push({ key: '', value: '' })" x-show="row.options.length < 10">
                    <x-admin.icon name="plus" class="h-3.5 w-3.5" /> 添加属性
                </button>
            </div>
        </div>
    </x-admin.repeater>
</x-admin.card>
