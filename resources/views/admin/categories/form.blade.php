@php
    $editing = $category->exists;
    $readonly = $category->exists && ! auth('admin')->user()->can('update', $category);
    $zh = \App\Support\Locales::chineseEnabled();
    $slugHint = '网址里 /category/ 后面的部分，例如 /category/indoor-rental-led-display。只能用英文字母、数字、- 和 _，不能和其他分类重复（包括子分类）。留空时按英文名称自动生成（Indoor Rental LED Display → indoor-rental-led-display）。'
        .($editing ? '改了以后旧网址会打不开。' : '');
@endphp
<x-layouts.admin :title="$editing ? '编辑分类' : '新增分类'">
    <form method="POST" action="{{ $editing ? route('admin.categories.update', $category) : route('admin.categories.store') }}" class="w-full space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑分类：'.($category->name_zh ?: $category->name) : '新增分类'" :back="route('admin.categories.index')"
                             description="商品按分类归档，顾客在前台按分类浏览商品；分类可以有子分类。">
            @if ($editing)
                <x-slot:actions>
                    @if ($category->is_active)
                        <a href="{{ route('categories.show', $category) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 在前台查看</a>
                    @endif
                    @if (auth('admin')->user()->can('create', App\Models\Category::class))
                        <a href="{{ route('admin.categories.create', ['parent' => $category->id]) }}" class="adm-btn adm-btn-secondary"><x-admin.icon name="plus" class="h-4 w-4" /> 添加子分类</a>
                    @endif
                </x-slot:actions>
            @endif
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">
            <x-admin.settings-panel title="分类信息" description="分类页顶部显示分类名称和描述，下面列出这个分类里的商品。">
                <x-admin.settings-group number="1" title="基本信息">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.zh><x-admin.input name="name_zh" label="中文名称" :value="$category->name_zh" maxlength="255" hint="中文访客看到的名称；留空时显示英文名称。" /></x-admin.zh>
                        <x-admin.input name="name" label="英文名称" :value="$category->name" required maxlength="255" autofocus placeholder="Indoor Rental LED Display" />
                        <x-admin.combobox name="parent_id" label="上级分类" :options="$parentOptions" :value="$category->parent_id" placeholder="无（顶级分类）" />
                        <x-admin.input name="slug" label="网址名称" :value="$category->slug" maxlength="255" class="font-mono" placeholder="indoor-rental-led-display" :hint="$slugHint" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="描述">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.zh><x-admin.textarea name="description_zh" label="中文描述" :value="$category->description_zh" rows="3" hint="中文访客看到的描述；留空时显示英文描述。" /></x-admin.zh>
                        <x-admin.textarea name="description" label="英文描述" :value="$category->description" rows="3" hint="显示在分类页的标题下面；留空不显示。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="分类配图">
                    <x-admin.media-picker name="image" :value="$category->image" />
                </x-admin.settings-group>

                <x-admin.settings-group number="4" title="分类里的商品">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.select name="spec_template_id" label="参数模板" :options="$templateOptions" :value="$category->spec_template_id"
                                        :placeholder="$inheritedTemplate ? '沿用上级分类（'.$inheritedTemplate->name.'）' : '不选择'"
                                        hint="在这个分类里新建商品时自动套用，决定商品要填哪些参数。子分类没选时沿用上级分类的模板。" />
                        @if ($editing)
                            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-[13px] sm:self-start">
                                <p class="text-[11px] font-bold text-slate-400">本分类商品</p>
                                <div class="mt-1 flex items-center justify-between gap-3">
                                    <span class="text-slate-600">直接归属这个分类的商品 <strong class="font-mono text-slate-900">{{ $productCount }}</strong> 个</span>
                                    @if ($canViewProducts)
                                        <a href="{{ route('admin.products.index', ['category' => $category->id]) }}" class="font-bold text-sky-700 hover:underline">查看商品 →</a>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>

            <x-admin.settings-panel title="搜索引擎和显示设置">
                <x-admin.settings-group number="1" title="搜索引擎优化（SEO）"
                                        :description="'只给搜索引擎和浏览器看，不显示在分类页里。SEO 标题显示在搜索结果和浏览器标签上，后面自动加上店铺名称，留空时用分类名称；SEO 描述是搜索结果里标题下面的一两句介绍，留空时用分类描述（描述也没填时用店铺名称）；关键词留空就不加。'.($zh ? '中文访客看到中文的几项，中文留空时用英文的。' : '')">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.zh><x-admin.input name="meta_title_zh" label="SEO 标题（中文）" :value="$category->meta_title_zh" maxlength="255" /></x-admin.zh>
                        <x-admin.input name="meta_title" label="SEO 标题（英文）" :value="$category->meta_title" maxlength="255" />
                        <x-admin.zh><x-admin.input name="meta_keywords_zh" label="关键词（中文）" :value="$category->meta_keywords_zh" maxlength="500" /></x-admin.zh>
                        <x-admin.input name="meta_keywords" label="关键词（英文）" :value="$category->meta_keywords" maxlength="500" hint="多个用英文逗号分隔。" />
                        <x-admin.zh><x-admin.textarea name="meta_description_zh" label="SEO 描述（中文）" :value="$category->meta_description_zh" rows="2" maxlength="500" /></x-admin.zh>
                        <x-admin.textarea name="meta_description" label="SEO 描述（英文）" :value="$category->meta_description" rows="2" maxlength="500" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="显示设置">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.switch name="is_active" label="在前台显示" hint="关闭后分类页打不开。" :checked="(bool) $category->is_active" />
                        <x-admin.input name="sort_order" label="排序" type="number" min="0" max="65535" :value="$category->sort_order" hint="数字小的排在前面；留空时排在同级最后。也可以在分类列表里直接拖动排序。" />
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </fieldset>

        <x-admin.form-actions :submit="$editing ? '保存修改' : '添加分类'" :cancel="route('admin.categories.index')" :readonly="$readonly">
            @unless ($editing)
                <button type="submit" name="_continue" value="1" class="adm-btn adm-btn-secondary" title="保存后留在这个页面，上级分类保持不变">保存并继续添加</button>
            @endunless
        </x-admin.form-actions>
    </form>
</x-layouts.admin>
