{{-- 商品表单区块：报价配套清单（模板打开「报价配套」或没有模板时）。 --}}
@php($zh = \App\Support\Locales::chineseEnabled())
<x-admin.card id="quote" class="adm-section" title="报价配套清单"
              description="在线报价器按这里核算每块屏需要的配件。数量规则里的 N：每 N 个箱体配 1 个、每块屏固定 N 个、每 N 个像素配 1 根网线。「含在箱体价格里」的项目会在商品页显示为价格包含的内容。">
    <datalist id="quote-component-products">
        @foreach ($componentOptions as $option)
            <option value="{{ $option['sku'] }}">{{ $option['label'] }}</option>
        @endforeach
    </datalist>
    <x-admin.repeater name="components" :rows="$componentRows" :max="30" add-label="添加配套项"
                      :blank="['id' => null, 'name' => '', 'name_zh' => '', 'component_sku' => '', 'quantity_rule' => 'per_cabinets', 'rule_value' => 1, 'price_mode' => 'included', 'unit' => 'pcs', 'note' => '']"
                      title="row.name_zh || row.name || '新配套项'" empty="没有配套清单。报价单里只列箱体。">
        <div class="grid gap-4 md:grid-cols-6">
            <div class="md:col-span-2">
                <label class="adm-label">名称（英文） <span class="text-rose-500">*</span></label>
                <input type="text" class="adm-input" :name="field(index, 'name')" x-model="row.name" maxlength="255" placeholder="Receiving card">
                <p class="adm-error" x-show="error(index, 'name')" x-text="error(index, 'name')"></p>
            </div>
            <div class="md:col-span-2" @if (! $zh) hidden @endif>
                <label class="adm-label">名称（中文）</label>
                <input type="text" class="adm-input" :name="field(index, 'name_zh')" x-model="row.name_zh" maxlength="255" placeholder="接收卡">
            </div>
            <div class="md:col-span-2">
                <label class="adm-label">数量规则</label>
                <select class="adm-input" :name="field(index, 'quantity_rule')" x-model="row.quantity_rule">
                    @foreach (\App\Enums\QuantityRule::options() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div x-show="row.quantity_rule !== 'optional'">
                <label class="adm-label">N</label>
                <input type="number" min="1" class="adm-input" :name="field(index, 'rule_value')" x-model="row.rule_value" placeholder="1">
                <p class="adm-error" x-show="error(index, 'rule_value')" x-text="error(index, 'rule_value')"></p>
            </div>
            <div>
                <label class="adm-label">单位</label>
                <input type="text" class="adm-input" :name="field(index, 'unit')" x-model="row.unit" maxlength="20" placeholder="pcs">
            </div>
            <div class="md:col-span-2" x-show="row.quantity_rule !== 'optional'">
                <label class="adm-label">计价方式</label>
                <select class="adm-input" :name="field(index, 'price_mode')" x-model="row.price_mode">
                    @foreach (\App\Enums\PriceMode::options() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <p class="adm-error" x-show="error(index, 'price_mode')" x-text="error(index, 'price_mode')"></p>
            </div>
            <div class="md:col-span-2">
                <label class="adm-label">关联配件商品（SKU）</label>
                <input type="text" class="adm-input font-mono" list="quote-component-products" :name="field(index, 'component_sku')" x-model="row.component_sku" maxlength="64" placeholder="输入 SKU 或名称选择">
                <p class="adm-hint" x-show="row.price_mode === 'charged'">单独收费时必填，报价按该商品价格（含阶梯价）计算，并可整单加入购物车。</p>
                <p class="adm-error" x-show="error(index, 'component_sku')" x-text="error(index, 'component_sku')"></p>
            </div>
            <div class="md:col-span-6">
                <label class="adm-label">说明</label>
                <input type="text" class="adm-input" :name="field(index, 'note')" x-model="row.note" maxlength="500" placeholder="Client must select a suitable sending card or video processor according to the required LAN cables.">
            </div>
        </div>
    </x-admin.repeater>
</x-admin.card>
