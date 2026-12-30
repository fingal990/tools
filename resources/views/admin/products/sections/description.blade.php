{{-- 商品表单区块：简短描述和详细描述（新建向导第二步；完整编辑页的「基本信息」里也有这些字段）。 --}}
@php
    $zh = \App\Support\Locales::chineseEnabled();
    $englishErrors = ! $zh || $errors->hasAny(['short_description', 'description']);
@endphp
<x-admin.card id="description" class="adm-section" :title="$zh ? '商品描述（中英双语）' : '商品描述'" :padding="false">
    <div x-data="{ lang: @js($englishErrors ? 'en' : 'zh') }">
        <div @class(['flex gap-1 border-b border-slate-100 px-4 pt-3', 'hidden' => ! $zh]) role="tablist">
            @foreach (['zh' => '中文', 'en' => 'English'] as $key => $tabLabel)
                <button type="button" role="tab" :aria-selected="lang === '{{ $key }}'" @click="lang = '{{ $key }}'"
                        class="-mb-px rounded-t-lg border-b-2 px-4 py-2 text-[13px] font-bold transition"
                        :class="lang === '{{ $key }}' ? 'border-sky-600 text-sky-700' : 'border-transparent text-slate-500 hover:text-slate-800'">{{ $tabLabel }}</button>
            @endforeach
        </div>
        <div class="space-y-5 p-6" x-show="lang === 'zh'" @if (! $zh) x-cloak @endif>
            <x-admin.textarea name="short_description_zh" label="简短描述（中文）" :value="$product->short_description_zh" rows="2" maxlength="1000" />
            <x-admin.rich-editor name="description_zh" label="详细描述（中文）" :value="$product->description_zh" />
        </div>
        <div class="space-y-5 p-6" x-show="lang === 'en'" @if ($zh) x-cloak @endif>
            <x-admin.textarea name="short_description" label="简短描述（英文）" :value="$product->short_description" rows="2" maxlength="1000" hint="显示在前台商品页价格下方。" />
            <x-admin.rich-editor name="description" label="详细描述（英文）" :value="$product->description" />
        </div>
    </div>
</x-admin.card>
