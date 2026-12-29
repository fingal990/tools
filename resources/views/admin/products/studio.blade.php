@php
    $editing = $product->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $product);
    $datetime = fn ($value) => $value?->format('Y-m-d\TH:i');
    $sections = [
        ['id' => 'basic', 'label' => '基本信息'],
        ['id' => 'media', 'label' => '商品图片'],
        ['id' => 'specs', 'label' => 'LED 参数'],
        ['id' => 'pricing', 'label' => '价格与促销'],
        ['id' => 'inventory', 'label' => '库存与物流'],
        ['id' => 'variants', 'label' => '规格'],
        ['id' => 'quote', 'label' => '报价配套'],
        ['id' => 'organize', 'label' => '分类与品牌'],
        ['id' => 'seo', 'label' => 'SEO'],
    ];
    $zh = \App\Support\Locales::chineseEnabled();
    $checks = array_values(array_filter([
        ['label' => '至少一张商品图片', 'section' => 'media', 'fields' => ['images[]']],
        $zh ? ['label' => '中文名称', 'section' => 'basic', 'fields' => ['name_zh']] : null,
        ['label' => '商品描述', 'section' => 'basic', 'fields' => $zh ? ['description', 'description_zh'] : ['description']],
        ['label' => '销售价格', 'section' => 'pricing', 'fields' => ['price']],
        ['label' => '有库存或按订单生产', 'section' => 'inventory', 'fields' => ['quantity', 'variants[*][quantity]', '_made_to_order']],
        ['label' => '所属分类', 'section' => 'organize', 'fields' => ['categories[]']],
        ['label' => 'SEO 描述', 'section' => 'seo', 'fields' => $zh ? ['meta_description', 'meta_description_zh'] : ['meta_description']],
    ]));
    $englishErrors = ! $zh || $errors->hasAny(['name', 'short_description', 'description']);
    $blankVariant = ['id' => null, 'name' => '', 'name_zh' => '', 'sku' => '', 'price' => '', 'quantity' => 0, 'options' => []];
@endphp

<x-layouts.admin :title="$editing ? '编辑商品' : '新建商品'">
    @if ($editing && auth('admin')->user()->can('delete', $product))
        <form id="delete-product" method="POST" action="{{ route('admin.products.destroy', $product) }}" x-data
              x-confirm="{ title: '删除商品', message: '删除后无法恢复。已下单的订单不受影响。', danger: true }">
            @csrf
            @method('DELETE')
        </form>
    @endif

    <form id="product-form" method="POST" action="{{ $editing ? route('admin.products.update', $product) : route('admin.products.store') }}" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <x-admin.studio :title="$editing ? ($product->name_zh ?: $product->name) : '新建商品'" :subtitle="$editing && $product->sku ? 'SKU '.$product->sku : null"
                        :close-url="route('admin.products.index')" form-id="product-form" :sections="$sections" :checks="$checks"
                        :save-text="$editing ? '保存修改' : '创建商品'" :readonly="$readonly">
            <x-slot:actions>
                @if ($editing && $product->is_active)
                    <a href="{{ route('products.show', $product) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary hidden md:inline-flex"><x-admin.icon name="external" class="h-4 w-4" /> 前台查看</a>
                @endif
            </x-slot:actions>

            @if ($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3 text-[13px] text-rose-700" role="alert">
                    <strong>有 {{ $errors->count() }} 处需要修改：</strong>{{ $errors->first() }}
                </div>
            @endif

            <x-admin.card id="basic" class="adm-section" :title="$zh ? '基本信息（中英双语）' : '基本信息'" :padding="false">
                <div x-data="{ lang: @js($englishErrors ? 'en' : 'zh') }">
                    <div @class(['flex gap-1 border-b border-slate-100 px-4 pt-3', 'hidden' => ! $zh]) role="tablist">
                        @foreach (['zh' => '中文', 'en' => 'English'] as $key => $tabLabel)
                            <button type="button" role="tab" :aria-selected="lang === '{{ $key }}'" @click="lang = '{{ $key }}'"
                                    class="-mb-px rounded-t-lg border-b-2 px-4 py-2 text-[13px] font-bold transition"
                                    :class="lang === '{{ $key }}' ? 'border-sky-600 text-sky-700' : 'border-transparent text-slate-500 hover:text-slate-800'">{{ $tabLabel }}</button>
                        @endforeach
                    </div>
                    <div class="space-y-5 p-6" x-show="lang === 'zh'" @if (! $zh) x-cloak @endif>
                        <x-admin.input name="name_zh" label="中文名称" :value="$product->name_zh" maxlength="255" placeholder="例如：极光系列智能 LED 驱动电源" />
                        <x-admin.textarea name="short_description_zh" label="简短描述（中文）" :value="$product->short_description_zh" rows="2" maxlength="1000" />
                        <x-admin.rich-editor name="description_zh" label="详细描述（中文）" :value="$product->description_zh" />
                    </div>
                    <div class="space-y-5 p-6" x-show="lang === 'en'" @if ($zh) x-cloak @endif>
                        <x-admin.input name="name" label="英文名称" :value="$product->name" required maxlength="255" />
                        <x-admin.textarea name="short_description" label="简短描述（英文）" :value="$product->short_description" rows="2" maxlength="1000" />
                        <x-admin.rich-editor name="description" label="详细描述（英文）" :value="$product->description" />
                    </div>
                </div>
                <div class="grid gap-5 border-t border-slate-100 p-6 sm:grid-cols-2">
                    <x-admin.input name="slug" label="URL 别名" :value="$product->slug" maxlength="255" hint="商品链接地址；留空时根据英文名称自动生成。" class="font-mono" />
                    <x-admin.input name="sku" label="SKU 编号" :value="$product->sku" maxlength="64" class="font-mono" />
                </div>
            </x-admin.card>

            <x-admin.card id="media" class="adm-section" title="商品图片" description="第一张是主图。最多 {{ App\Http\Requests\Admin\ProductRequest::MAX_IMAGES }} 张。">
                <x-admin.media-picker name="images" :value="$product->images ?? []" multiple :max="App\Http\Requests\Admin\ProductRequest::MAX_IMAGES" alt-name="image_alts" :alts="$product->image_alts ?? []" />
            </x-admin.card>

            @php($spec = $product->spec ?? new \App\Models\ProductSpec)
            <x-admin.card id="specs" class="adm-section" title="LED 参数" description="箱体类商品填写点间距和箱体宽高后，可以用在线报价器自动核算。配件类商品可以留空。尺寸单位毫米。">
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    <x-admin.input name="spec[pixel_pitch]" label="点间距" type="number" step="0.001" min="0.1" :value="$spec->pitchLabel()" suffix="mm" placeholder="4.81" />
                    <x-admin.input name="spec[led_type]" label="灯珠型号" :value="$spec->led_type" maxlength="50" placeholder="SMD2020" />
                    <x-admin.select name="spec[encapsulation]" label="封装工艺" :options="array_combine(\App\Models\ProductSpec::ENCAPSULATIONS, \App\Models\ProductSpec::ENCAPSULATIONS)" :value="$spec->encapsulation" placeholder="未设置" />
                    <x-admin.select name="spec[environment]" label="使用环境" :options="['indoor' => '室内 Indoor', 'outdoor' => '室外 Outdoor']" :value="$spec->environment" placeholder="未设置" />
                    <x-admin.input name="spec[module_width]" label="模组宽度" type="number" min="1" :value="$spec->module_width" suffix="mm" placeholder="250" />
                    <x-admin.input name="spec[module_height]" label="模组高度" type="number" min="1" :value="$spec->module_height" suffix="mm" placeholder="250" />
                    <x-admin.input name="spec[cabinet_width]" label="箱体宽度" type="number" min="1" :value="$spec->cabinet_width" suffix="mm" placeholder="500" />
                    <x-admin.input name="spec[cabinet_height]" label="箱体高度" type="number" min="1" :value="$spec->cabinet_height" suffix="mm" placeholder="500" />
                    <x-admin.input name="spec[cabinet_weight]" label="箱体重量" type="number" step="0.01" min="0" :value="$spec->weightLabel()" suffix="kg" placeholder="8" />
                    <x-admin.input name="spec[max_power]" label="最大功耗" type="number" min="0" :value="$spec->max_power" suffix="W/㎡" placeholder="640" />
                    <x-admin.input name="spec[avg_power]" label="平均功耗" type="number" min="0" :value="$spec->avg_power" suffix="W/㎡" placeholder="200" />
                    <x-admin.input name="spec[model]" label="型号（Model No）" :value="$spec->model" maxlength="100" placeholder="ISR-P4.81-500x500" />
                    <x-admin.input name="spec[brightness]" label="亮度" :value="$spec->brightness" maxlength="100" placeholder="500-700 cd/sqm, adjustable" wrapper-class="lg:col-span-2" />
                    <x-admin.input name="spec[refresh_rate]" label="刷新率" :value="$spec->refresh_rate" maxlength="100" placeholder=">3840 Hz" wrapper-class="lg:col-span-2" />
                    <x-admin.input name="spec[ip_rating]" label="防护等级" :value="$spec->ip_rating" maxlength="50" placeholder="IP30" wrapper-class="lg:col-span-2" />
                    <x-admin.input name="spec[service_access]" label="维护方式" :value="$spec->service_access" maxlength="150" placeholder="Front service (magnetic modules) or rear service" wrapper-class="lg:col-span-2" />
                </div>
                @if ($spec->moduleResolution() || $spec->cabinetResolution())
                    <p class="mt-4 rounded-xl bg-sky-50 px-4 py-2.5 text-xs text-sky-800">
                        自动计算：
                        @if ($r = $spec->moduleResolution()) 模组分辨率 {{ $r[0] }}×{{ $r[1] }} @endif
                        @if ($r = $spec->cabinetResolution()) · 箱体分辨率 {{ $r[0] }}×{{ $r[1] }} @endif
                        @if ($r = $spec->modulesPerCabinet()) · 每箱 {{ $r[0] }}×{{ $r[1] }} 个模组 @endif
                    </p>
                @endif

                <div class="mt-6">
                    <div class="adm-label">附加参数 <span class="font-normal text-slate-400">— 前台参数表里排在固定参数后面，例如 材质、输入电压、工作温湿度、默认接收卡</span></div>
                    <x-admin.repeater name="spec[extra]" :rows="$specExtraRows" :blank="['label' => '', 'value' => '']" add-label="添加参数" :max="30" title="row.label || '新参数'" empty="没有附加参数。">
                        <div class="grid gap-3 sm:grid-cols-[1fr_2fr]">
                            <input type="text" class="adm-input" :name="field(index, 'label')" x-model="row.label" maxlength="100" placeholder="Cabinet material" aria-label="参数名称">
                            <input type="text" class="adm-input" :name="field(index, 'value')" x-model="row.value" maxlength="255" placeholder="Die-casting aluminium" aria-label="参数值">
                        </div>
                    </x-admin.repeater>
                </div>
                <div class="mt-5">
                    <x-admin.textarea name="spec[note]" label="参数备注" :value="$spec->note" rows="2" maxlength="2000" hint="显示在参数表下方和 PDF 报价单里，例如「主控（发送卡/视频处理器）不含在价格里」。" />
                </div>
            </x-admin.card>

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

            <x-admin.card id="inventory" class="adm-section" title="库存与物流">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-admin.select name="stock_status" label="库存状态" :options="\App\Enums\StockStatus::options()" :value="$product->stock_status?->value ?? 'in_stock'" required
                                    onchange="document.getElementById('stock-mto').value = this.value === 'made_to_order' ? '1' : ''"
                                    hint="按订单生产：不限购买数量，下单不扣库存，前台显示 Made to order。" />
                    {{-- 只给资料完整度用：按订单生产也算「可以购买」 --}}
                    <input type="hidden" id="stock-mto" name="_made_to_order" value="{{ old('stock_status', $product->stock_status?->value) === 'made_to_order' ? '1' : '' }}">
                    <x-admin.input name="lead_time" label="交期说明" :value="$product->lead_time" maxlength="150" placeholder="Ships within 15 days" hint="按订单生产时显示在价格下方（英文）。" />
                    <x-admin.input name="quantity" label="库存数量" type="number" :value="$product->quantity" hint="商品有规格时，以各规格的库存为准。" />
                    <x-admin.input name="weight" label="重量" type="number" min="0" :value="$product->weight" suffix="克" hint="按重量计算运费。" />
                </div>
            </x-admin.card>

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

            <x-admin.card id="organize" class="adm-section" title="分类与品牌">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-admin.combobox name="categories" label="所属分类" :options="$categoryOptions" :value="old('categories', $product->categories->pluck('id')->all())" multiple placeholder="选择分类" />
                    <x-admin.combobox name="brand_id" label="品牌" :options="$brands" :value="$product->brand_id" placeholder="无品牌" />
                </div>
            </x-admin.card>

            <x-admin.card id="seo" class="adm-section" title="SEO" description="留空时使用商品名称和简短描述。">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-admin.zh><x-admin.input name="meta_title_zh" label="SEO 标题（中文）" :value="$product->meta_title_zh" maxlength="255" /></x-admin.zh>
                    <x-admin.input name="meta_title" label="SEO 标题（英文）" :value="$product->meta_title" maxlength="255" />
                    <x-admin.zh><x-admin.input name="meta_keywords_zh" label="关键词（中文）" :value="$product->meta_keywords_zh" maxlength="500" /></x-admin.zh>
                    <x-admin.input name="meta_keywords" label="关键词（英文）" :value="$product->meta_keywords" maxlength="500" hint="多个用英文逗号分隔，例如 p3.91 led screen, rental led panel。" />
                    <x-admin.zh><x-admin.textarea name="meta_description_zh" label="SEO 描述（中文）" :value="$product->meta_description_zh" rows="2" maxlength="500" /></x-admin.zh>
                    <x-admin.textarea name="meta_description" label="SEO 描述（英文）" :value="$product->meta_description" rows="2" maxlength="500" />
                </div>
            </x-admin.card>

            <x-slot:aside>
                <fieldset @disabled($readonly) class="adm-card space-y-5 p-5">
                    <h3 class="text-sm font-extrabold text-slate-900">上架状态</h3>
                    <x-admin.switch name="is_active" label="在店铺前台显示" :checked="(bool) $product->is_active" />
                    <x-admin.switch name="is_featured" label="首页精选推荐" :checked="(bool) $product->is_featured" />
                </fieldset>
                @if ($editing)
                    <div class="adm-card space-y-2 p-5 text-xs text-slate-500">
                        <div>创建于 {{ $product->created_at?->format('Y-m-d H:i') }}</div>
                        <div>更新于 {{ $product->updated_at?->format('Y-m-d H:i') }}</div>
                        @if ($product->rating_count)
                            <div>评分 {{ number_format($product->rating_avg, 1) }}（{{ $product->rating_count }} 条评价）</div>
                        @endif
                        @can('delete', $product)
                            <button type="submit" form="delete-product" class="adm-btn adm-btn-secondary mt-3 w-full text-rose-600"><x-admin.icon name="trash" class="h-4 w-4" /> 删除商品</button>
                        @endcan
                    </div>
                @endif
            </x-slot:aside>
        </x-admin.studio>
    </form>
</x-layouts.admin>
