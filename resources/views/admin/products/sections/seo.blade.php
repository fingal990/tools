{{-- 商品表单区块：SEO（前台商品页的 <title> 和 meta description）。 --}}
<x-admin.card id="seo" class="adm-section" title="搜索引擎优化（SEO）" description="SEO 标题显示在浏览器标签页上，Google 等搜索结果里通常显示 SEO 标题和描述。留空时使用商品名称和简短描述。">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-admin.zh><x-admin.input name="meta_title_zh" label="SEO 标题（中文）" :value="$product->meta_title_zh" maxlength="255" /></x-admin.zh>
        <x-admin.input name="meta_title" label="SEO 标题（英文）" :value="$product->meta_title" maxlength="255" />
        <x-admin.zh><x-admin.input name="meta_keywords_zh" label="关键词（中文）" :value="$product->meta_keywords_zh" maxlength="500" /></x-admin.zh>
        <x-admin.input name="meta_keywords" label="关键词（英文）" :value="$product->meta_keywords" maxlength="500" hint="多个用英文逗号分隔，例如 p3.91 led screen, rental led panel。" />
        <x-admin.zh><x-admin.textarea name="meta_description_zh" label="SEO 描述（中文）" :value="$product->meta_description_zh" rows="2" maxlength="500" /></x-admin.zh>
        <x-admin.textarea name="meta_description" label="SEO 描述（英文）" :value="$product->meta_description" rows="2" maxlength="500" />
    </div>
</x-admin.card>
