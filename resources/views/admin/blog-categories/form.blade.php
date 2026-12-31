@php
    $editing = $category->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $category);
    $canDelete = $editing && auth('admin')->user()->can('delete', $category);
    $title = $editing ? '编辑博客分类：'.($category->name_zh ?: $category->name) : '新增博客分类';
@endphp
<x-layouts.admin :title="$editing ? '编辑博客分类' : '新增博客分类'">
    <x-admin.edit-page :title="$title"
                       description="博客文章按分类归档，顾客在博客页点分类标签只看这个分类的文章。"
                       :back="route('admin.blog-categories.index')"
                       :action="$editing ? route('admin.blog-categories.update', $category) : route('admin.blog-categories.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :submit="$editing ? '保存修改' : '添加分类'"
                       :delete-form="$canDelete ? 'delete-blog-category' : null" delete-label="删除分类">
        <x-admin.form-section icon="tag" title="基本信息" en="Basic Info" required
                              description="分类启用、并且至少有一篇已发布的文章时，才会出现在博客页的分类标签里。">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="name" label="英文名称" en="English Name" :value="$category->name" required maxlength="255" />
                <x-admin.zh><x-admin.input name="name_zh" label="中文名称" en="Chinese Name" :value="$category->name_zh" maxlength="255" hint="中文访客看到的名称；留空时显示英文名称。" /></x-admin.zh>
                <x-admin.input name="slug" label="网址名称" en="URL Slug" :value="$category->slug" maxlength="255" class="font-mono" wrapper-class="sm:col-span-2"
                               hint="网址里 /blog/category/ 后面的部分。只能用英文字母、数字、- 和 _；留空时根据英文名称生成。" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="doc" tone="indigo" title="分类说明" en="Description" langs>
            <x-admin.lang-pane lang="en">
                <x-admin.textarea name="description" label="分类说明" en="Description" :value="$category->description" rows="3" maxlength="1000" hint="显示在分类页的标题下方。" />
            </x-admin.lang-pane>
            <x-admin.lang-pane lang="zh">
                <x-admin.textarea name="description_zh" label="分类说明" en="Description" :value="$category->description_zh" rows="3" maxlength="1000" hint="中文访客看到的说明；留空时显示英文说明。" />
            </x-admin.lang-pane>
        </x-admin.form-section>

        <x-slot:publish>
            <x-admin.switch name="is_active" label="在前台显示" en="Visible" hint="停用后分类页打不开，但分类下的文章仍然能打开。" :checked="(bool) $category->is_active" />
            <x-admin.sort-input name="sort_order" label="排序" en="Sort Order" :value="$category->sort_order" :min="0" :max="100000" hint="前台分类标签里数字小的排在前面。" />
        </x-slot:publish>

        @if ($editing)
            <x-slot:aside>
                <x-admin.side-card title="关联文章" :badge="$category->posts_count.' 篇'">
                    <p>这个分类下有 <strong class="font-mono text-slate-900">{{ $category->posts_count }}</strong> 篇文章，包括草稿和定时发布的；前台只显示已发布的。</p>
                </x-admin.side-card>

                @if ($category->is_active)
                    <x-admin.side-card title="前台直达链接" variant="muted" :links="[['分类页', route('blog.category', $category)]]" />
                @endif
            </x-slot:aside>
        @endif
    </x-admin.edit-page>

    @if ($canDelete)
        <x-admin.delete-form id="delete-blog-category" :action="route('admin.blog-categories.destroy', $category)" title="删除博客分类"
                             :message="$category->posts_count > 0 ? '这个分类下的 '.$category->posts_count.' 篇文章会变成未分类，文章本身不受影响。' : '删除后无法恢复。'" />
    @endif
</x-layouts.admin>
