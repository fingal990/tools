{{-- 商品表单区块：基本信息（名称、描述、SKU、网址名称）。完整编辑页用；新建向导第一步只用 partials/sku-slug-fields。 --}}
@php
    $zh = \App\Support\Locales::chineseEnabled();
    $englishErrors = ! $zh || $errors->hasAny(['name', 'short_description', 'description']);
@endphp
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
        @include('admin.products.partials.sku-slug-fields')
    </div>
</x-admin.card>
