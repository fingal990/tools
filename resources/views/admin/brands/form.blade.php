@php
    $editing = $brand->exists;
    $readonly = $brand->exists && ! auth('admin')->user()->can('update', $brand);
@endphp
<x-layouts.admin :title="$editing ? '编辑品牌' : '新增品牌'">
    <x-admin.edit-page :title="$editing ? '编辑品牌：'.$brand->name : '新增品牌'"
                       description="编辑商品时可以选择品牌，品牌名称显示在商品详情页的商品标题上方。"
                       :back="route('admin.brands.index')"
                       :action="$editing ? route('admin.brands.update', $brand) : route('admin.brands.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :submit="$editing ? '保存修改' : '添加品牌'">
        <x-admin.form-section icon="tag" title="品牌名称" en="Brand Name" required>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="name" label="英文名称" en="English Name" :value="$brand->name" required maxlength="255" />
                <x-admin.zh><x-admin.input name="name_zh" label="中文名称" en="Chinese Name" :value="$brand->name_zh" maxlength="255" hint="中文访客看到的名称；留空时显示英文名称。" /></x-admin.zh>
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="photo" tone="indigo" title="品牌 Logo" en="Logo">
            <x-admin.media-picker name="logo" label="品牌 Logo" en="Logo" :value="$brand->logo" />
        </x-admin.form-section>

        <x-admin.form-section icon="link" tone="slate" title="网址名称" en="URL Slug">
            <x-admin.input name="slug" label="网址名称" en="URL Slug" :value="$brand->slug" maxlength="255" hint="留空时根据英文名称自动生成。" class="font-mono" />
        </x-admin.form-section>

        <x-slot:publish>
            <x-admin.switch name="is_active" label="在前台显示" en="Visible" :checked="(bool) $brand->is_active" hint="关闭后，前台商品页不再显示这个品牌的名称；商品照常显示和销售。" />
        </x-slot:publish>

        @if ($editing)
            <x-slot:aside>
                <x-admin.side-card title="关联商品" :badge="$productCount.' 个商品'"
                                   :links="$canViewProducts ? [['在商品列表里查看', route('admin.products.index', ['brand' => $brand->id])]] : []">
                    <p>选了这个品牌的商品 <strong class="font-mono text-slate-900">{{ $productCount }}</strong> 个。</p>
                </x-admin.side-card>
            </x-slot:aside>
        @endif
    </x-admin.edit-page>
</x-layouts.admin>
