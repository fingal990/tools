@php
    $editing = $product->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $product);
    $datetime = fn ($value) => $value?->format('Y-m-d\TH:i');
    $sections = [
        ['id' => 'basic', 'label' => '基本信息'],
        ['id' => 'media', 'label' => '商品图片'],
        ['id' => 'pricing', 'label' => '价格与促销'],
        ['id' => 'inventory', 'label' => '库存与物流'],
        ['id' => 'variants', 'label' => '规格'],
        ['id' => 'organize', 'label' => '分类与品牌'],
        ['id' => 'seo', 'label' => 'SEO'],
    ];
    $checks = [
        ['label' => '至少一张商品图片', 'section' => 'media', 'fields' => ['images[]']],
        ['label' => '中文名称', 'section' => 'basic', 'fields' => ['name_zh']],
        ['label' => '商品描述', 'section' => 'basic', 'fields' => ['description', 'description_zh']],
        ['label' => '销售价格', 'section' => 'pricing', 'fields' => ['price']],
        ['label' => '有库存', 'section' => 'inventory', 'fields' => ['quantity', 'variants[*][quantity]']],
        ['label' => '所属分类', 'section' => 'organize', 'fields' => ['categories[]']],
        ['label' => 'SEO 描述', 'section' => 'seo', 'fields' => ['meta_description', 'meta_description_zh']],
    ];
    $englishErrors = $errors->hasAny(['name', 'short_description', 'description']);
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

            <x-admin.card id="basic" class="adm-section" title="基本信息（中英双语）" :padding="false">
                <div x-data="{ lang: @js($englishErrors ? 'en' : 'zh') }">
                    <div class="flex gap-1 border-b border-slate-100 px-4 pt-3" role="tablist">
                        @foreach (['zh' => '中文', 'en' => 'English'] as $key => $tabLabel)
                            <button type="button" role="tab" :aria-selected="lang === '{{ $key }}'" @click="lang = '{{ $key }}'"
                                    class="-mb-px rounded-t-lg border-b-2 px-4 py-2 text-[13px] font-bold transition"
                                    :class="lang === '{{ $key }}' ? 'border-sky-600 text-sky-700' : 'border-transparent text-slate-500 hover:text-slate-800'">{{ $tabLabel }}</button>
                        @endforeach
                    </div>
                    <div class="space-y-5 p-6" x-show="lang === 'zh'">
                        <x-admin.input name="name_zh" label="中文名称" :value="$product->name_zh" maxlength="255" placeholder="例如：极光系列智能 LED 驱动电源" />
                        <x-admin.textarea name="short_description_zh" label="简短描述（中文）" :value="$product->short_description_zh" rows="2" maxlength="1000" />
                        <x-admin.rich-editor name="description_zh" label="详细描述（中文）" :value="$product->description_zh" />
                    </div>
                    <div class="space-y-5 p-6" x-show="lang === 'en'" x-cloak>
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
                <x-admin.media-picker name="images" :value="$product->images ?? []" multiple :max="App\Http\Requests\Admin\ProductRequest::MAX_IMAGES" />
            </x-admin.card>

            <x-admin.card id="pricing" class="adm-section" title="价格与促销">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-admin.money name="price" label="销售价格" :value="$product->price" required />
                    <x-admin.money name="compare_at_price" label="划线原价" :value="$product->compare_at_price" hint="高于销售价时，前台显示划线价。" />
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
                    <x-admin.input name="quantity" label="库存数量" type="number" :value="$product->quantity" hint="商品有规格时，以各规格的库存为准。" />
                    <x-admin.input name="weight" label="重量" type="number" min="0" :value="$product->weight" suffix="克" hint="按重量计算运费。" />
                </div>
            </x-admin.card>

            <x-admin.card id="variants" class="adm-section" title="规格" description="可选。商品有不同尺寸、功率或颜色时添加，每个规格有自己的库存，价格留空时使用商品价格。">
                <x-admin.repeater name="variants" :rows="$variantRows" :blank="$blankVariant" add-label="添加规格" title="row.name_zh || row.name || '新规格'" empty="没有规格，按单一商品销售。">
                    <div class="grid gap-4 md:grid-cols-5">
                        <div>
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

            <x-admin.card id="organize" class="adm-section" title="分类与品牌">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-admin.combobox name="categories" label="所属分类" :options="$categoryOptions" :value="old('categories', $product->categories->pluck('id')->all())" multiple placeholder="选择分类" />
                    <x-admin.combobox name="brand_id" label="品牌" :options="$brands" :value="$product->brand_id" placeholder="无品牌" />
                </div>
            </x-admin.card>

            <x-admin.card id="seo" class="adm-section" title="SEO" description="留空时使用商品名称和简短描述。">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-admin.input name="meta_title_zh" label="SEO 标题（中文）" :value="$product->meta_title_zh" maxlength="255" />
                    <x-admin.input name="meta_title" label="SEO 标题（英文）" :value="$product->meta_title" maxlength="255" />
                    <x-admin.textarea name="meta_description_zh" label="SEO 描述（中文）" :value="$product->meta_description_zh" rows="2" maxlength="500" />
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
