@use('App\Models\Page')
@php
    $editing = $page->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $page);
    $canDelete = $editing && auth('admin')->user()->can('delete', $page);
    $zh = \App\Support\Locales::chineseEnabled();
    // 商品页、结账页和页脚按这些网址名称找政策页（Page::policyLinks / urlFor）
    $linkedSlug = $editing && in_array($page->slug, [Page::SHIPPING, Page::RETURNS, Page::PAYMENT, Page::PRIVACY, Page::TERMS], true);
    $slugHint = '网址里 /pages/ 后面的部分，例如 /pages/about-us。只能用英文字母、数字、- 和 _，不能和其他页面重复。留空时按英文标题自动生成（About Us → about-us）。'
        .($editing ? '改了以后旧网址会打不开。' : '')
        .($linkedSlug ? '商品页、结账页或页脚会按「'.$page->slug.'」自动链接到这个页面，改了以后那些链接不再显示。' : '');
@endphp
<x-layouts.admin :title="$editing ? '编辑页面' : '新建页面'">
    <x-admin.edit-page :title="$editing ? '编辑页面：'.($page->title_zh ?: $page->title) : '新建页面'"
                       description="关于我们、联系我们、配送和退换货政策这类独立页面，可以放到页脚或顶部导航里。"
                       :back="route('admin.pages.index')"
                       :action="$editing ? route('admin.pages.update', $page) : route('admin.pages.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :submit="$editing ? '保存修改' : '创建页面'"
                       :status="$editing ? ($page->is_published ? '已发布' : '草稿') : null"
                       :status-color="$editing ? ($page->is_published ? 'emerald' : 'slate') : null"
                       :delete-form="$canDelete ? 'delete-page' : null" delete-label="删除页面">
        <x-admin.form-section icon="doc" title="基本信息" en="Basic Info" required>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="title" label="英文标题" en="English Title" :value="$page->title" required maxlength="255" placeholder="About Us" />
                <x-admin.zh><x-admin.input name="title_zh" label="中文标题" en="Chinese Title" :value="$page->title_zh" maxlength="255" hint="中文访客看到的标题；留空时显示英文标题。" /></x-admin.zh>
                <x-admin.input name="slug" label="网址名称" en="URL Slug" :value="$page->slug" maxlength="255" class="font-mono" placeholder="about-us" :hint="$slugHint" />
                <x-admin.select name="template" label="页面模板" en="Template" :options="Page::TEMPLATES" :value="$page->template" required
                                hint="联系我们模板会在正文下方显示留言表单和店铺设置里的邮箱、电话、地址。" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="pencil" tone="indigo" title="正文" en="Content" langs required>
            {{-- x-admin.rich-editor 没有 en：标签写在外面的 x-admin.field 上，编辑器自己输出提示和错误 --}}
            <x-admin.lang-pane lang="en">
                <x-admin.field label="页面内容" en="Page Content" required>
                    <x-admin.rich-editor name="content" :value="$page->content" />
                </x-admin.field>
            </x-admin.lang-pane>
            <x-admin.lang-pane lang="zh">
                <x-admin.field label="页面内容" en="Page Content">
                    <x-admin.rich-editor name="content_zh" :value="$page->content_zh" hint="中文访客看到的内容；留空时显示英文内容。" />
                </x-admin.field>
            </x-admin.lang-pane>
        </x-admin.form-section>

        <x-admin.form-section icon="search" tone="emerald" title="搜索引擎优化" en="SEO" langs
                              :description="'只给搜索引擎和浏览器看，不显示在页面正文里。SEO 标题显示在搜索结果和浏览器标签上，后面自动加上店铺名称，留空时用页面标题；SEO 描述是搜索结果里标题下面的一两句介绍，留空时用店铺名称；关键词留空就不加。'.($zh ? '中文访客看到中文的几项，中文留空时用英文的。' : '')">
            @foreach (['en' => '', 'zh' => '_zh'] as $lang => $suffix)
                <x-admin.lang-pane :lang="$lang" class="grid gap-5 sm:grid-cols-2">
                    <x-admin.input :name="'meta_title'.$suffix" label="SEO 标题" en="SEO Title" :value="$page->{'meta_title'.$suffix}" maxlength="255" />
                    <x-admin.input :name="'meta_keywords'.$suffix" label="SEO 关键词" en="Meta Keywords" :value="$page->{'meta_keywords'.$suffix}" maxlength="500" hint="多个用英文逗号分隔。" />
                    <x-admin.textarea :name="'meta_description'.$suffix" label="SEO 描述" en="Meta Description" :value="$page->{'meta_description'.$suffix}" rows="2" maxlength="500" wrapper-class="sm:col-span-2" />
                </x-admin.lang-pane>
            @endforeach
        </x-admin.form-section>

        <x-slot:publish>
            <x-admin.switch name="is_published" label="发布" en="Published" hint="未发布的页面在前台打不开。" :checked="(bool) $page->is_published" />
            <x-admin.switch name="show_in_header" label="在顶部导航显示" en="Show in Header" hint="默认排在顶部导航的博客后面，适合关于我们、联系我们。位置可以在 网站内容 → 导航菜单 里调整。" :checked="(bool) $page->show_in_header" />
            <x-admin.switch name="show_in_footer" label="在页脚显示链接" en="Show in Footer" :checked="(bool) $page->show_in_footer" />
            <x-admin.select name="footer_group" label="页脚分栏" en="Footer Column" :options="Page::FOOTER_GROUPS" :value="$page->footer_group" required
                            hint="页脚分三栏：客户服务、关于我们、政策条款。" />
            <x-admin.sort-input name="sort_order" label="排序" en="Sort Order" :value="$page->sort_order" :min="0" :max="65535" hint="页脚和顶部导航里数字小的排在前面。" />
        </x-slot:publish>

        @if ($editing && $page->is_published)
            <x-slot:aside>
                <x-admin.side-card title="前台直达链接" variant="muted" :links="[['页面', route('pages.show', $page)]]" />
            </x-slot:aside>
        @endif
    </x-admin.edit-page>

    @if ($canDelete)
        <x-admin.delete-form id="delete-page" :action="route('admin.pages.destroy', $page)" title="删除页面" message="删除后指向这个页面的链接会打不开。" />
    @endif
</x-layouts.admin>
