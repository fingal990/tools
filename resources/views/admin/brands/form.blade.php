@php
    $editing = $brand->exists;
    $readonly = $brand->exists && ! auth('admin')->user()->can('update', $brand);
@endphp
<x-layouts.admin :title="$editing ? '编辑品牌' : '新增品牌'">
    <form method="POST" action="{{ $editing ? route('admin.brands.update', $brand) : route('admin.brands.store') }}" class="w-full space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑品牌：'.$brand->name : '新增品牌'" :back="route('admin.brands.index')"
                             description="编辑商品时可以选择品牌，品牌名称显示在商品详情页的商品标题上方。" />

        <fieldset @disabled($readonly) class="min-w-0">
            <x-admin.settings-panel title="品牌信息">
                <x-admin.settings-group number="1" title="品牌名称">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.zh><x-admin.input name="name_zh" label="中文名称" :value="$brand->name_zh" maxlength="255" hint="中文访客看到的名称；留空时显示英文名称。" /></x-admin.zh>
                        <x-admin.input name="name" label="英文名称" :value="$brand->name" required maxlength="255" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="品牌 Logo">
                    <x-admin.media-picker name="logo" label="品牌 Logo" :value="$brand->logo" />
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="网址和状态">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="slug" label="URL 别名" :value="$brand->slug" maxlength="255" hint="留空时根据英文名称自动生成。" class="font-mono" />
                        <div class="sm:pt-6">
                            <x-admin.switch name="is_active" label="在前台显示" :checked="(bool) $brand->is_active" />
                        </div>
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </fieldset>

        <x-admin.form-actions :submit="$editing ? '保存修改' : '添加品牌'" :cancel="route('admin.brands.index')" :readonly="$readonly" />
    </form>
</x-layouts.admin>
