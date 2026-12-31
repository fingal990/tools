@php
    $editing = $case->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $case);
    $canDelete = $editing && auth('admin')->user()->can('delete', $case);
    $zh = \App\Support\Locales::chineseEnabled();
    $slugHint = '网址里 /projects/ 后面的部分，例如 /projects/dubai-stadium-ribbon-screen。只能用英文字母、数字、- 和 _，不能和其他案例重复。留空时按英文标题自动生成（Dubai Stadium Ribbon Screen → dubai-stadium-ribbon-screen）。'
        .($editing ? '改了以后旧网址会打不开。' : '');
@endphp
<x-layouts.admin :title="$editing ? '编辑工程案例' : '新增工程案例'">
    <x-admin.edit-page :title="$editing ? '编辑工程案例：'.($case->title_zh ?: $case->title) : '新增工程案例'"
                       description="做过的 LED 屏项目，显示在前台的工程案例页，也可以推荐到首页。"
                       :back="route('admin.project-cases.index')"
                       :action="$editing ? route('admin.project-cases.update', $case) : route('admin.project-cases.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :submit="$editing ? '保存修改' : '添加案例'"
                       :delete-form="$canDelete ? 'delete-case' : null" delete-label="删除案例">
        <x-admin.form-section icon="doc" title="基本信息" en="Basic Info" required>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="title" label="英文标题" en="English Title" :value="$case->title" required maxlength="255" placeholder="Outdoor P3.91 rental screen for a music festival" />
                <x-admin.zh><x-admin.input name="title_zh" label="中文标题" en="Chinese Title" :value="$case->title_zh" maxlength="255" hint="中文访客看到的标题；留空时显示英文标题。" /></x-admin.zh>
                <x-admin.input name="slug" label="网址名称" en="URL Slug" :value="$case->slug" maxlength="255" class="font-mono" placeholder="dubai-stadium-ribbon-screen" :hint="$slugHint" wrapper-class="sm:col-span-2" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="map-pin" tone="sky" title="项目信息" en="Project Info" description="显示在案例页和案例列表卡片上，用英文填写。">
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <x-admin.input name="application" label="应用场景" en="Application" :value="$case->application" maxlength="60" list="case-applications" hint="前台按它分组筛选。" />
                    <datalist id="case-applications">
                        @foreach (App\Models\ProjectCase::APPLICATIONS as $application)
                            <option value="{{ $application }}"></option>
                        @endforeach
                    </datalist>
                </div>
                <x-admin.input name="screen_spec" label="屏幕规格" en="Screen Spec" :value="$case->screen_spec" maxlength="255" placeholder="P3.91 outdoor rental, 6 m × 3.5 m" />
                <x-admin.input name="location" label="地点" en="Location" :value="$case->location" maxlength="150" placeholder="Dubai" />
                <x-admin.select name="country" label="国家/地区" en="Country / Region" :options="config('countries')" :value="$case->country" placeholder="未设置" />
                <x-admin.input name="year" label="年份" en="Year" type="number" min="1990" max="2100" :value="$case->year" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="pencil" tone="indigo" title="摘要和正文" en="Summary & Content" langs>
            {{-- x-admin.rich-editor 没有 en：标签写在外面的 x-admin.field 上，编辑器自己输出提示和错误 --}}
            <x-admin.lang-pane lang="en" class="space-y-5">
                <x-admin.textarea name="summary" label="摘要" en="Summary" :value="$case->summary" rows="2" maxlength="1000" hint="显示在案例列表卡片上；留空时截取正文开头。" />
                <x-admin.field label="正文" en="Content">
                    <x-admin.rich-editor name="content" :value="$case->content" hint="项目背景、安装环境、客户反馈等。" />
                </x-admin.field>
            </x-admin.lang-pane>
            <x-admin.lang-pane lang="zh" class="space-y-5">
                <x-admin.textarea name="summary_zh" label="摘要" en="Summary" :value="$case->summary_zh" rows="2" maxlength="1000" hint="中文访客看到的摘要；留空时显示英文摘要。" />
                <x-admin.field label="正文" en="Content">
                    <x-admin.rich-editor name="content_zh" :value="$case->content_zh" hint="中文访客看到的正文；留空时显示英文正文。" />
                </x-admin.field>
            </x-admin.lang-pane>
        </x-admin.form-section>

        <x-admin.form-section icon="photo" tone="amber" title="图片" en="Images">
            <x-admin.media-picker name="images" label="项目图集" en="Gallery" :value="$case->images ?? []" multiple :max="App\Models\ProjectCase::MAX_IMAGES" alt-name="image_alts" :alts="$case->image_alts ?? []" />
            <x-admin.media-picker name="cover" label="封面图" en="Cover Image" :value="$case->cover" hint="显示在案例列表卡片上；留空时用图集第一张。" />
        </x-admin.form-section>

        <x-admin.form-section icon="bag" tone="violet" title="相关商品" en="Related Products" description="显示在案例页底部。前台只显示上架中的商品。">
            <x-admin.combobox name="product_ids" :options="$productOptions" :value="$linkedProducts" multiple :max="App\Models\ProjectCase::MAX_PRODUCTS"
                              placeholder="搜索并选择商品" :hint="'最多 '.App\Models\ProjectCase::MAX_PRODUCTS.' 个，按选择的顺序显示。'" />
        </x-admin.form-section>

        <x-admin.form-section icon="search" tone="emerald" title="搜索引擎优化" en="SEO" langs
                              :description="'只给搜索引擎和浏览器看，不显示在案例页里。SEO 标题显示在搜索结果和浏览器标签上，后面自动加上店铺名称，留空时用案例标题；SEO 描述是搜索结果里标题下面的一两句介绍，留空时用摘要（没有摘要时取正文开头）；关键词留空就不加。'.($zh ? '中文访客看到中文的几项，中文留空时用英文的。' : '')">
            @foreach (['en' => '', 'zh' => '_zh'] as $lang => $suffix)
                <x-admin.lang-pane :lang="$lang" class="grid gap-5 sm:grid-cols-2">
                    <x-admin.input :name="'meta_title'.$suffix" label="SEO 标题" en="SEO Title" :value="$case->{'meta_title'.$suffix}" maxlength="255" />
                    <x-admin.input :name="'meta_keywords'.$suffix" label="SEO 关键词" en="Meta Keywords" :value="$case->{'meta_keywords'.$suffix}" maxlength="500" hint="多个用英文逗号分隔。" />
                    <x-admin.textarea :name="'meta_description'.$suffix" label="SEO 描述" en="Meta Description" :value="$case->{'meta_description'.$suffix}" rows="2" maxlength="500" wrapper-class="sm:col-span-2" />
                </x-admin.lang-pane>
            @endforeach
        </x-admin.form-section>

        <x-slot:publish>
            <x-admin.switch name="is_active" label="在前台显示" en="Visible" hint="关闭后案例页打不开，案例列表里也不显示。" :checked="(bool) $case->is_active" />
            <x-admin.switch name="is_featured" label="首页推荐" en="Featured" hint="首页的工程案例栏目最多显示 3 个推荐案例，按排序取前 3 个。" :checked="(bool) $case->is_featured" />
            <x-admin.sort-input name="sort_order" label="排序" en="Sort Order" :value="$case->sort_order ?? 0" :min="0" :max="9999" hint="数字小的排在前面。" />
        </x-slot:publish>

        @if ($editing)
            <x-slot:aside>
                <x-admin.side-card title="关联商品" :badge="count($linkedProducts).' 个'">
                    <p>已关联 <strong class="font-mono text-slate-900">{{ count($linkedProducts) }}</strong> 个商品，案例页底部只显示其中上架中的。</p>
                </x-admin.side-card>

                @if ($case->is_active && Route::has('projects.show'))
                    <x-admin.side-card title="前台直达链接" variant="muted" :links="[['案例页', route('projects.show', $case)]]" />
                @endif
            </x-slot:aside>
        @endif
    </x-admin.edit-page>

    @if ($canDelete)
        <x-admin.delete-form id="delete-case" :action="route('admin.project-cases.destroy', $case)" title="删除工程案例" message="删除后前台链接会打不开。" />
    @endif
</x-layouts.admin>
