{{-- 商品表单区块：分类与品牌。 --}}
<x-admin.card id="organize" class="adm-section" title="分类与品牌">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-admin.combobox name="categories" label="所属分类" :options="$categoryOptions" :value="old('categories', $product->categories->pluck('id')->all())" multiple placeholder="选择分类" />
        <x-admin.combobox name="brand_id" label="品牌" :options="$brands" :value="$product->brand_id" placeholder="无品牌" />
    </div>
</x-admin.card>
