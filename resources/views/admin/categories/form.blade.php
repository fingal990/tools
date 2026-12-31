@php
    $admin = auth('admin')->user();
    $editing = $category->exists;
    $readonly = $editing && ! $admin->can('update', $category);
    $canCreate = $admin->can('create', App\Models\Category::class);
    $canDelete = $editing && $admin->can('delete', $category);
    $zh = \App\Support\Locales::chineseEnabled();
    $displayName = $category->name_zh ?: $category->name;
    $slugHint = '网址里 /category/ 后面的部分，例如 /category/indoor-rental-led-display。只能用英文字母、数字、- 和 _，不能和其他分类重复（包括子分类）。留空时按英文名称自动生成（Indoor Rental LED Display → indoor-rental-led-display）。'
        .($editing ? '改了以后旧网址会打不开。' : '');
    // 和分类列表的删除确认（components/category-tree.js remove()）说法一致
    $deleteMessage = "删除「{$displayName}」后无法恢复。"
        .($children->isNotEmpty() ? "它的 {$children->count()} 个子分类会变成顶级分类。" : '')
        .($productCount > 0 ? "{$productCount} 个商品只是不再属于这个分类，不会被删除。" : '');
    $childLinks = $children->take(8)->map(fn ($child) => [$child->name_zh ?: $child->name, route('admin.categories.edit', $child)])->all();
@endphp
<x-layouts.admin :title="$editing ? '编辑分类' : '新增分类'">
    <x-admin.edit-page :title="$editing ? '编辑分类：'.$displayName : '新增分类'"
                       description="商品按分类归档，顾客在前台按分类浏览商品；分类可以有子分类。"
                       :back="route('admin.categories.index')"
                       :action="$editing ? route('admin.categories.update', $category) : route('admin.categories.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :submit="$editing ? '保存修改' : '添加分类'"
                       :delete-form="$canDelete ? 'delete-category' : null" delete-label="删除分类">
        <x-admin.form-section icon="tag" title="基本信息" en="Basic Info" required>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="name" label="英文名称" en="English Name" :value="$category->name" required maxlength="255" autofocus placeholder="Indoor Rental LED Display" />
                <x-admin.zh><x-admin.input name="name_zh" label="中文名称" en="Chinese Name" :value="$category->name_zh" maxlength="255" hint="中文访客看到的名称；留空时显示英文名称。" /></x-admin.zh>
                <x-admin.combobox name="parent_id" label="上级分类" en="Parent Category" :options="$parentOptions" :value="$category->parent_id" placeholder="无（顶级分类）" />
                <x-admin.input name="slug" label="网址名称" en="URL Slug" :value="$category->slug" maxlength="255" class="font-mono" placeholder="indoor-rental-led-display"
                               :hint="$slugHint" wrapper-class="sm:col-span-2" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="photo" tone="indigo" title="描述与配图" en="Description & Image" langs
                              description="描述显示在前台分类页的标题下面；没填 SEO 描述时，搜索结果里的介绍也用它。">
            <x-admin.lang-pane lang="en">
                <x-admin.textarea name="description" label="分类描述" en="Description" :value="$category->description" rows="4" hint="显示在分类页的标题下面；留空不显示。" />
            </x-admin.lang-pane>
            <x-admin.lang-pane lang="zh">
                <x-admin.textarea name="description_zh" label="分类描述" en="Description" :value="$category->description_zh" rows="4" hint="中文访客看到的描述；留空时显示英文描述。" />
            </x-admin.lang-pane>
            <x-admin.media-picker name="image" label="分类配图" en="Category Image" :value="$category->image" />
        </x-admin.form-section>

        <x-admin.form-section icon="layers" tone="amber" title="商品与参数模板" en="Products & Spec Template">
            <x-admin.select name="spec_template_id" label="参数模板" en="Spec Template" :options="$templateOptions" :value="$category->spec_template_id"
                            :placeholder="$inheritedTemplate ? '沿用上级分类（'.$inheritedTemplate->name.'）' : '不选择'"
                            hint="在这个分类里新建商品时自动套用，决定商品要填哪些参数。子分类没选时沿用上级分类的模板。" />
        </x-admin.form-section>

        <x-admin.form-section icon="search" tone="emerald" title="搜索引擎优化" en="SEO" langs
                              :description="'只给搜索引擎和浏览器看，不显示在分类页里。SEO 标题显示在搜索结果和浏览器标签上，后面自动加上店铺名称，留空时用分类名称；SEO 描述是搜索结果里标题下面的一两句介绍，留空时用分类描述（描述也没填时用店铺名称）；关键词留空就不加。'.($zh ? '中文访客看到中文的几项，中文留空时用英文的。' : '')">
            @foreach (['en' => '', 'zh' => '_zh'] as $lang => $suffix)
                <x-admin.lang-pane :lang="$lang" class="grid gap-5 sm:grid-cols-2">
                    <x-admin.input :name="'meta_title'.$suffix" label="SEO 标题" en="SEO Title" :value="$category->{'meta_title'.$suffix}" maxlength="255" />
                    <x-admin.input :name="'meta_keywords'.$suffix" label="SEO 关键词" en="Meta Keywords" :value="$category->{'meta_keywords'.$suffix}" maxlength="500" hint="多个用英文逗号分隔。" />
                    <x-admin.textarea :name="'meta_description'.$suffix" label="SEO 描述" en="Meta Description" :value="$category->{'meta_description'.$suffix}" rows="2" maxlength="500" wrapper-class="sm:col-span-2" />
                </x-admin.lang-pane>
            @endforeach
        </x-admin.form-section>

        <x-slot:publish>
            <x-admin.switch name="is_active" label="在前台显示" en="Visible" hint="关闭后分类页打不开。" :checked="(bool) $category->is_active" />
            <x-admin.sort-input name="sort_order" label="排序" en="Sort Order" :value="$category->sort_order" :min="0" :max="65535"
                                hint="数字小的排在前面；留空时排在同级最后。也可以在分类列表里直接拖动排序。" />
        </x-slot:publish>

        @unless ($editing)
            <x-slot:buttons>
                <button type="submit" name="_continue" value="1" class="adm-btn adm-btn-secondary w-full py-2" title="保存后留在这个页面，上级分类保持不变">保存并继续添加</button>
            </x-slot:buttons>
        @endunless

        @if ($editing)
            <x-slot:aside>
                <x-admin.side-card title="关联商品概览" :badge="$productCount.' 个商品'"
                                   :links="$canViewProducts ? [['在商品列表里查看', route('admin.products.index', ['category' => $category->id])]] : []">
                    <p>本分类商品 <strong class="font-mono text-slate-900">{{ $productCount }}</strong> 个，只算直接放在这个分类里的；前台分类页还会列出子分类里的商品。</p>
                </x-admin.side-card>

                <x-admin.side-card title="下属子分类" :badge="$children->count().' 个'" :links="$childLinks">
                    @if ($children->isEmpty())
                        <p>还没有子分类。</p>
                    @elseif ($children->count() > 8)
                        <p>下面是前 8 个，全部子分类在<a href="{{ route('admin.categories.index') }}" class="font-bold text-sky-700 hover:underline">分类列表</a>里。</p>
                    @endif
                    @if ($canCreate)
                        <x-slot:footer>
                            <a href="{{ route('admin.categories.create', ['parent' => $category->id]) }}" class="adm-btn adm-btn-secondary w-full py-2"><x-admin.icon name="plus" class="h-4 w-4" /> 添加子分类</a>
                        </x-slot:footer>
                    @endif
                </x-admin.side-card>

                @if ($category->is_active)
                    <x-admin.side-card title="前台直达链接" variant="muted" :links="[['分类页', route('categories.show', $category)]]" />
                @endif
            </x-slot:aside>
        @endif
    </x-admin.edit-page>

    @if ($canDelete)
        <x-admin.delete-form id="delete-category" :action="route('admin.categories.destroy', $category)" title="删除分类" :message="$deleteMessage" />
    @endif
</x-layouts.admin>
