@php
    $editing = $brand->exists;
    $readonly = $brand->exists && ! auth('admin')->user()->can('update', $brand);
@endphp
<x-layouts.admin :title="$editing ? '编辑品牌' : '新增品牌'">
    <form method="POST" action="{{ $editing ? route('admin.brands.update', $brand) : route('admin.brands.store') }}" class="mx-auto w-full max-w-3xl space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif


        <x-admin.page-header :title="$editing ? '编辑品牌：'.$brand->name : '新增品牌'" :back="route('admin.brands.index')">
            <x-slot:actions>
                @unless ($readonly)
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '添加品牌' }}</button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">

        <x-admin.card title="品牌信息">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.zh><x-admin.input name="name_zh" label="中文名称" :value="$brand->name_zh" maxlength="255" /></x-admin.zh>
                <x-admin.input name="name" label="英文名称" :value="$brand->name" required maxlength="255" />
                <x-admin.input name="slug" label="URL 别名" :value="$brand->slug" maxlength="255" hint="留空时根据英文名称自动生成。" class="font-mono" />
                <div class="pt-6">
                    <x-admin.switch name="is_active" label="在前台显示" :checked="(bool) $brand->is_active" />
                </div>
                <x-admin.media-picker name="logo" label="品牌 Logo" :value="$brand->logo" class="sm:col-span-2" />
            </div>
        </x-admin.card>

        <div class="flex justify-end gap-2">
            <a href="{{ route('admin.brands.index') }}" class="adm-btn adm-btn-secondary">取消</a>
            @unless ($readonly)
                <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '添加品牌' }}</button>
            @endunless
        </div>
        </fieldset>
    </form>
</x-layouts.admin>
