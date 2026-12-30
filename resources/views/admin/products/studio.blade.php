@php
    $editing = $product->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $product);
    $showLed = $template === null || $template->uses_led_specs;
    $showQuote = $template === null || $template->uses_quote_components;
    $sections = array_values(array_filter([
        ['id' => 'basic', 'label' => '基本信息'],
        ['id' => 'media', 'label' => '商品图片'],
        ['id' => 'specs', 'label' => '参数'],
        ['id' => 'pricing', 'label' => '价格与促销'],
        ['id' => 'inventory', 'label' => '库存与物流'],
        ['id' => 'variants', 'label' => '规格'],
        $showQuote ? ['id' => 'quote', 'label' => '报价配套'] : null,
        ['id' => 'organize', 'label' => '分类与品牌'],
        ['id' => 'seo', 'label' => 'SEO'],
    ]));
    // 这次提交的区块：模板不需要的报价配套不提交，保存时保持不变
    $formSections = [...array_column($sections, 'id'), 'description', 'status'];
    $zh = \App\Support\Locales::chineseEnabled();
    $checks = array_values(array_filter([
        ['label' => '至少一张商品图片', 'section' => 'media', 'fields' => ['images[]']],
        $zh ? ['label' => '中文名称', 'section' => 'basic', 'fields' => ['name_zh']] : null,
        ['label' => '商品描述', 'section' => 'basic', 'fields' => $zh ? ['description', 'description_zh'] : ['description']],
        $template?->uses_led_specs ? ['label' => '点间距和箱体尺寸', 'section' => 'specs', 'fields' => ['spec[pixel_pitch]', 'spec[cabinet_width]', 'spec[cabinet_height]'], 'all' => true] : null,
        ['label' => '销售价格', 'section' => 'pricing', 'fields' => ['price']],
        ['label' => '有库存或按订单生产', 'section' => 'inventory', 'fields' => ['quantity', 'variants[*][quantity]', '_made_to_order']],
        ['label' => '所属分类', 'section' => 'organize', 'fields' => ['categories[]']],
        ['label' => 'SEO 描述', 'section' => 'seo', 'fields' => $zh ? ['meta_description', 'meta_description_zh'] : ['meta_description']],
    ]));
@endphp

<x-layouts.admin :title="$editing ? '编辑商品' : '新建商品'">
    @if ($editing && auth('admin')->user()->can('delete', $product))
        <form id="delete-product" method="POST" action="{{ route('admin.products.destroy', $product) }}" x-data
              x-confirm="{ title: '删除商品', message: '删除后无法恢复。已下单的订单不受影响。', danger: true }">
            @csrf
            @method('DELETE')
        </form>
    @endif

    @if ($editing && auth('admin')->user()->can('create', App\Models\Product::class))
        <form id="duplicate-product" method="POST" action="{{ route('admin.products.duplicate', $product) }}" x-data
              x-confirm="{ title: '复制商品', message: '复制出一个未上架的新商品（名称加 (Copy)，SKU 清空），页面上还没保存的修改不会复制。', confirmText: '复制' }">
            @csrf
        </form>
    @endif

    <form id="product-form" method="POST" action="{{ $editing ? route('admin.products.update', $product) : route('admin.products.store') }}" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif
        @foreach ($formSections as $formSection)
            <input type="hidden" name="_sections[]" value="{{ $formSection }}">
        @endforeach

        <x-admin.studio :title="$editing ? ($product->name_zh ?: $product->name) : '新建商品'" :subtitle="$editing && $product->sku ? 'SKU '.$product->sku : null"
                        :close-url="route('admin.products.index')" form-id="product-form" :sections="$sections" :checks="$checks"
                        :save-text="$editing ? '保存修改' : '创建商品'" :readonly="$readonly">
            <x-slot:actions>
                @if ($editing && auth('admin')->user()->can('create', App\Models\Product::class))
                    <button type="submit" form="duplicate-product" class="adm-btn adm-btn-secondary hidden md:inline-flex"><x-admin.icon name="copy" class="h-4 w-4" /> 复制</button>
                @endif
                @if ($editing && $product->is_active)
                    <a href="{{ route('products.show', $product) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary hidden md:inline-flex"><x-admin.icon name="external" class="h-4 w-4" /> 前台查看</a>
                @endif
            </x-slot:actions>

            @if ($editing && $product->missingSku() && ! $readonly)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3 text-[13px] text-rose-700" role="alert">
                    <span><strong>这个商品还没有 SKU。</strong>SKU 是必填项，保存前请在「基本信息」里填写。</span>
                    <button type="button" class="font-bold underline" onclick="document.getElementById('f-sku')?.scrollIntoView({ block: 'center' }); document.getElementById('f-sku')?.focus()">去填写 →</button>
                </div>
            @endif

            @if ($editing && $product->setup_step !== null && ! $readonly)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3 text-[13px] text-amber-900" role="status">
                    <span>这个商品的新建向导还没完成（到第 {{ $product->setup_step }} 步）。在这里保存后，向导就算完成。</span>
                    <a href="{{ route('admin.products.setup', [$product, $product->setup_step]) }}" class="font-bold text-amber-900 underline">继续向导 →</a>
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3 text-[13px] text-rose-700" role="alert">
                    <strong>有 {{ $errors->count() }} 处需要修改：</strong>{{ $errors->first() }}
                </div>
            @endif

            @include('admin.products.sections.basic')
            @include('admin.products.sections.media')
            @include('admin.products.sections.specs')
            @include('admin.products.sections.pricing')
            @include('admin.products.sections.inventory')
            @include('admin.products.sections.variants')
            @if ($showQuote)
                @include('admin.products.sections.quote')
            @endif
            @include('admin.products.sections.organize')
            @include('admin.products.sections.seo')

            <x-slot:aside>
                <fieldset @disabled($readonly) class="adm-card space-y-5 p-5">
                    <h3 class="text-sm font-extrabold text-slate-900">上架状态</h3>
                    <x-admin.switch name="is_active" label="在店铺前台显示" :checked="(bool) $product->is_active" />
                    <x-admin.switch name="is_featured" label="首页精选推荐" :checked="(bool) $product->is_featured" />
                </fieldset>

                @if ($editing)
                    <div class="adm-card space-y-3 p-5" id="template-card">
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="text-sm font-extrabold text-slate-900">参数模板</h3>
                            @unless ($readonly)
                                <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm text-sky-700" @click="$dispatch('open-modal', 'switch-template')">
                                    {{ $template ? '更换模板' : '选择模板' }}
                                </button>
                            @endunless
                        </div>
                        @if ($template)
                            <p class="flex items-center gap-2 text-[13px] font-bold text-slate-800"><x-admin.icon name="adjustments" class="h-4 w-4 text-indigo-500" /> {{ $template->name }}</p>
                            <ul class="space-y-1 text-[12px] text-slate-500">
                                <li>{{ $template->fields->count() }} 个模板参数</li>
                                <li>LED 核心参数：{{ $template->uses_led_specs ? '显示' : '不显示' }}</li>
                                <li>报价配套：{{ $template->uses_quote_components ? '显示' : '不显示' }}</li>
                            </ul>
                        @else
                            <p class="text-[12px] leading-relaxed text-slate-500">还没有选择参数模板，编辑页显示全部区块。选择模板后只显示这类商品需要的区块，并按模板填写参数。</p>
                        @endif
                        @if ($categoryTemplateMismatch !== [])
                            <p class="rounded-xl bg-amber-50 px-3 py-2 text-[12px] leading-relaxed text-amber-800" role="status">
                                @foreach ($categoryTemplateMismatch as $categoryName => $templateName)
                                    分类「{{ $categoryName }}」的模板是「{{ $templateName }}」{{ $loop->last ? '' : '；' }}
                                @endforeach
                                ，和这个商品不一样。
                            </p>
                        @endif
                    </div>

                    @if (($inquiries ?? null) !== null)
                        <div class="adm-card p-5" id="product-inquiries">
                            <div class="flex items-center justify-between gap-3">
                                <h3 class="text-sm font-extrabold text-slate-900">询盘 <span class="font-mono text-slate-400">{{ $inquiries['total'] }}</span></h3>
                                @if ($inquiries['total'] > 0)
                                    <a href="{{ route('admin.contact-messages.index', ['product' => $product->id]) }}" class="text-[12px] font-bold text-sky-700 hover:underline">查看全部 →</a>
                                @endif
                            </div>
                            @if ($inquiries['total'] === 0)
                                <p class="mt-2 text-[12px] text-slate-500">还没有顾客询问这个商品。</p>
                            @else
                                <div class="mt-3 flex flex-wrap gap-1.5">
                                    @foreach ($inquiries['counts'] as $row)
                                        <a href="{{ route('admin.contact-messages.index', ['product' => $product->id, 'status' => $row['status']->value]) }}">
                                            <x-admin.badge :color="$row['status']->color()">{{ $row['status']->label() }} {{ $row['count'] }}</x-admin.badge>
                                        </a>
                                    @endforeach
                                </div>
                                <ul class="mt-4 divide-y divide-slate-100 text-[12px]">
                                    @foreach ($inquiries['recent'] as $inquiry)
                                        <li class="py-2">
                                            <a href="{{ route('admin.contact-messages.show', $inquiry) }}" class="group block">
                                                <span class="flex items-center justify-between gap-2">
                                                    <span class="truncate font-bold text-slate-700 group-hover:text-sky-700">{{ $inquiry->name }}</span>
                                                    <x-admin.badge :color="$inquiry->status->color()">{{ $inquiry->status->label() }}</x-admin.badge>
                                                </span>
                                                <span class="mt-0.5 block text-[11px] text-slate-400">{{ $inquiry->created_at?->format('Y-m-d H:i') }}{{ $inquiry->quantity ? ' · '.$inquiry->quantity : '' }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endif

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

    @if ($editing && ! $readonly)
        @include('admin.products.partials.switch-template')
    @endif
</x-layouts.admin>
