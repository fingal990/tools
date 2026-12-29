@php
    $editing = $category->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $category);
    $canDelete = $editing && auth('admin')->user()->can('delete', $category);
    $title = $editing ? '编辑博客分类：'.($category->name_zh ?: $category->name) : '新增博客分类';
@endphp
<x-layouts.admin :title="$editing ? '编辑博客分类' : '新增博客分类'">
    <form method="POST" action="{{ $editing ? route('admin.blog-categories.update', $category) : route('admin.blog-categories.store') }}" class="mx-auto w-full max-w-3xl space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$title" :back="route('admin.blog-categories.index')">
            <x-slot:actions>
                @if ($canDelete)
                    <button type="submit" form="delete-blog-category" class="adm-btn adm-btn-secondary text-rose-600"><x-admin.icon name="trash" class="h-4 w-4" /> 删除</button>
                @endif
                @if ($editing && $category->is_active && Route::has('blog.category'))
                    <a href="{{ route('blog.category', $category) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 在前台查看</a>
                @endif
                @unless ($readonly)
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '添加分类' }}</button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">
            <x-admin.card title="分类信息">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-admin.zh><x-admin.input name="name_zh" label="中文名称" :value="$category->name_zh" maxlength="255" hint="中文访客看到的名称；留空时显示英文名称。" /></x-admin.zh>
                    <x-admin.input name="name" label="英文名称" :value="$category->name" required maxlength="255" />
                    <x-admin.zh><x-admin.textarea name="description_zh" label="中文说明" :value="$category->description_zh" rows="2" maxlength="1000" /></x-admin.zh>
                    <x-admin.textarea name="description" label="英文说明" :value="$category->description" rows="2" maxlength="1000" />
                </div>
            </x-admin.card>

            <x-admin.card title="显示设置">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-admin.input name="slug" label="URL 别名" :value="$category->slug" maxlength="255" class="font-mono"
                                   hint="分类地址是 /blog/category/别名；留空时根据英文名称生成。" />
                    <x-admin.input name="sort_order" label="排序" type="number" min="0" :value="$category->sort_order" hint="前台分类标签里数字小的排在前面。" />
                    <x-admin.switch name="is_active" label="在前台显示" hint="停用后分类页打不开，但分类下的文章仍然能打开。" :checked="(bool) $category->is_active" class="sm:col-span-2" />
                </div>
            </x-admin.card>

            @unless ($readonly)
                <div class="flex justify-end gap-2">
                    <a href="{{ route('admin.blog-categories.index') }}" class="adm-btn adm-btn-secondary">取消</a>
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '添加分类' }}</button>
                </div>
            @endunless
        </fieldset>
    </form>

    @if ($canDelete)
        <form id="delete-blog-category" method="POST" action="{{ route('admin.blog-categories.destroy', $category) }}" x-data
              x-confirm="{ title: '删除博客分类', message: @js($category->posts_count > 0 ? '这个分类下的 '.$category->posts_count.' 篇文章会变成未分类，文章本身不受影响。' : '删除后无法恢复。'), danger: true }">
            @csrf
            @method('DELETE')
        </form>
    @endif
</x-layouts.admin>
