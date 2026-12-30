@php
    $editing = $category->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $category);
    $canDelete = $editing && auth('admin')->user()->can('delete', $category);
    $title = $editing ? '编辑博客分类：'.($category->name_zh ?: $category->name) : '新增博客分类';
@endphp
<x-layouts.admin :title="$editing ? '编辑博客分类' : '新增博客分类'">
    <form method="POST" action="{{ $editing ? route('admin.blog-categories.update', $category) : route('admin.blog-categories.store') }}" class="w-full space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$title" :back="route('admin.blog-categories.index')"
                             description="博客文章按分类归档，顾客在博客页点分类标签只看这个分类的文章。">
            @if ($editing && $category->is_active && Route::has('blog.category'))
                <x-slot:actions>
                    <a href="{{ route('blog.category', $category) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 在前台查看</a>
                </x-slot:actions>
            @endif
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0">
            <x-admin.settings-panel title="分类信息" description="分类启用、并且至少有一篇已发布的文章时，才会出现在博客页的分类标签里。">
                <x-admin.settings-group number="1" title="名称和说明">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.zh><x-admin.input name="name_zh" label="中文名称" :value="$category->name_zh" maxlength="255" hint="中文访客看到的名称；留空时显示英文名称。" /></x-admin.zh>
                        <x-admin.input name="name" label="英文名称" :value="$category->name" required maxlength="255" />
                        <x-admin.zh><x-admin.textarea name="description_zh" label="中文说明" :value="$category->description_zh" rows="2" maxlength="1000" /></x-admin.zh>
                        <x-admin.textarea name="description" label="英文说明" :value="$category->description" rows="2" maxlength="1000" hint="显示在分类页的标题下方。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="网址和排序">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="slug" label="网址名称" :value="$category->slug" maxlength="255" class="font-mono"
                                       hint="网址里 /blog/category/ 后面的部分。只能用英文字母、数字、- 和 _；留空时根据英文名称生成。" />
                        <x-admin.input name="sort_order" label="排序" type="number" min="0" :value="$category->sort_order" hint="前台分类标签里数字小的排在前面。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="是否显示">
                    <x-admin.switch name="is_active" label="在前台显示" hint="停用后分类页打不开，但分类下的文章仍然能打开。" :checked="(bool) $category->is_active" />
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </fieldset>

        <x-admin.form-actions :submit="$editing ? '保存修改' : '添加分类'" :cancel="route('admin.blog-categories.index')" :readonly="$readonly"
                              :delete-form="$canDelete ? 'delete-blog-category' : null" />
    </form>

    @if ($canDelete)
        <x-admin.delete-form id="delete-blog-category" :action="route('admin.blog-categories.destroy', $category)" title="删除博客分类"
                             :message="$category->posts_count > 0 ? '这个分类下的 '.$category->posts_count.' 篇文章会变成未分类，文章本身不受影响。' : '删除后无法恢复。'" />
    @endif
</x-layouts.admin>
