@php
    $editing = $case->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $case);
    $canDelete = $editing && auth('admin')->user()->can('delete', $case);
    $zh = \App\Support\Locales::chineseEnabled();
    $slugHint = '网址里 /projects/ 后面的部分，例如 /projects/dubai-stadium-ribbon-screen。只能用英文字母、数字、- 和 _，不能和其他案例重复。留空时按英文标题自动生成（Dubai Stadium Ribbon Screen → dubai-stadium-ribbon-screen）。'
        .($editing ? '改了以后旧网址会打不开。' : '');
@endphp
<x-layouts.admin :title="$editing ? '编辑工程案例' : '新增工程案例'">
    <form method="POST" action="{{ $editing ? route('admin.project-cases.update', $case) : route('admin.project-cases.store') }}" class="w-full space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑工程案例：'.($case->title_zh ?: $case->title) : '新增工程案例'" :back="route('admin.project-cases.index')"
                             description="做过的 LED 屏项目，显示在前台的工程案例页，也可以推荐到首页。">
            @if ($editing && $case->is_active && Route::has('projects.show'))
                <x-slot:actions>
                    <a href="{{ route('projects.show', $case) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 在前台查看</a>
                </x-slot:actions>
            @endif
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">
            <x-admin.settings-panel title="案例内容" description="访客在案例页看到的标题、项目信息、正文、图片和用到的商品。">
                <x-admin.settings-group number="1" title="基本信息">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="title" label="英文标题" :value="$case->title" required maxlength="255" placeholder="Outdoor P3.91 rental screen for a music festival" />
                        <x-admin.zh><x-admin.input name="title_zh" label="中文标题" :value="$case->title_zh" maxlength="255" hint="中文访客看到的标题；留空时显示英文标题。" /></x-admin.zh>
                        <x-admin.input name="slug" label="网址名称" :value="$case->slug" maxlength="255" class="font-mono" placeholder="dubai-stadium-ribbon-screen" :hint="$slugHint" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="项目信息" description="显示在案例页和案例列表卡片上，用英文填写。">
                    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <x-admin.input name="application" label="应用场景（英文）" :value="$case->application" maxlength="60" list="case-applications" hint="前台按它分组筛选。" />
                            <datalist id="case-applications">
                                @foreach (App\Models\ProjectCase::APPLICATIONS as $application)
                                    <option value="{{ $application }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                        <x-admin.input name="screen_spec" label="屏幕规格（英文）" :value="$case->screen_spec" maxlength="255" placeholder="P3.91 outdoor rental, 6 m × 3.5 m" />
                        <x-admin.input name="location" label="地点（英文）" :value="$case->location" maxlength="150" placeholder="Dubai" />
                        <x-admin.select name="country" label="国家/地区" :options="config('countries')" :value="$case->country" placeholder="未设置" />
                        <x-admin.input name="year" label="年份" type="number" min="1990" max="2100" :value="$case->year" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="摘要和正文">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.textarea name="summary" label="英文摘要" :value="$case->summary" rows="2" maxlength="1000" hint="显示在案例列表卡片上；留空时截取正文开头。" />
                        <x-admin.zh><x-admin.textarea name="summary_zh" label="中文摘要" :value="$case->summary_zh" rows="2" maxlength="1000" hint="中文访客看到的摘要；留空时显示英文摘要。" /></x-admin.zh>
                        <x-admin.rich-editor name="content" label="英文正文" :value="$case->content" hint="项目背景、安装环境、客户反馈等。" class="sm:col-span-2" />
                        <x-admin.zh><x-admin.rich-editor name="content_zh" label="中文正文" :value="$case->content_zh" hint="中文访客看到的正文；留空时显示英文正文。" class="sm:col-span-2" /></x-admin.zh>
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="4" title="图片">
                    <div class="space-y-5">
                        <x-admin.media-picker name="images" label="项目图集" :value="$case->images ?? []" multiple :max="App\Models\ProjectCase::MAX_IMAGES" alt-name="image_alts" :alts="$case->image_alts ?? []" />
                        <x-admin.media-picker name="cover" label="封面图（可选）" :value="$case->cover" hint="显示在案例列表卡片上；留空时用图集第一张。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="5" title="相关商品" description="显示在案例页底部。前台只显示上架中的商品。">
                    <x-admin.combobox name="product_ids" :options="$productOptions" :value="$linkedProducts" multiple :max="App\Models\ProjectCase::MAX_PRODUCTS"
                                      placeholder="搜索并选择商品" :hint="'最多 '.App\Models\ProjectCase::MAX_PRODUCTS.' 个，按选择的顺序显示。'" />
                </x-admin.settings-group>
            </x-admin.settings-panel>

            <x-admin.settings-panel title="搜索引擎和显示设置">
                <x-admin.settings-group number="1" title="搜索引擎优化（SEO）"
                                        :description="'只给搜索引擎和浏览器看，不显示在案例页里。SEO 标题显示在搜索结果和浏览器标签上，后面自动加上店铺名称，留空时用案例标题；SEO 描述是搜索结果里标题下面的一两句介绍，留空时用摘要（没有摘要时取正文开头）；关键词留空就不加。'.($zh ? '中文访客看到中文的几项，中文留空时用英文的。' : '')">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="meta_title" label="SEO 标题（英文）" :value="$case->meta_title" maxlength="255" />
                        <x-admin.zh><x-admin.input name="meta_title_zh" label="SEO 标题（中文）" :value="$case->meta_title_zh" maxlength="255" /></x-admin.zh>
                        <x-admin.input name="meta_keywords" label="关键词（英文）" :value="$case->meta_keywords" maxlength="500" hint="多个用英文逗号分隔。" />
                        <x-admin.zh><x-admin.input name="meta_keywords_zh" label="关键词（中文）" :value="$case->meta_keywords_zh" maxlength="500" /></x-admin.zh>
                        <x-admin.textarea name="meta_description" label="SEO 描述（英文）" :value="$case->meta_description" rows="2" maxlength="500" />
                        <x-admin.zh><x-admin.textarea name="meta_description_zh" label="SEO 描述（中文）" :value="$case->meta_description_zh" rows="2" maxlength="500" /></x-admin.zh>
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="显示设置">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.switch name="is_active" label="在前台显示" hint="关闭后案例页打不开，案例列表里也不显示。" :checked="(bool) $case->is_active" />
                        <x-admin.switch name="is_featured" label="首页推荐" hint="首页的工程案例栏目最多显示 3 个推荐案例，按排序取前 3 个。" :checked="(bool) $case->is_featured" />
                        <x-admin.input name="sort_order" label="排序" type="number" min="0" :value="$case->sort_order ?? 0" hint="数字小的排在前面。" />
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </fieldset>

        <x-admin.form-actions :submit="$editing ? '保存修改' : '添加案例'" :cancel="route('admin.project-cases.index')" :readonly="$readonly"
                              :delete-form="$canDelete ? 'delete-case' : null" />
    </form>

    @if ($canDelete)
        <x-admin.delete-form id="delete-case" :action="route('admin.project-cases.destroy', $case)" title="删除工程案例" message="删除后前台链接会打不开。" />
    @endif
</x-layouts.admin>
