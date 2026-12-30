@use('App\Models\Page')
@php
    $editing = $page->exists;
    $readonly = $page->exists && ! auth('admin')->user()->can('update', $page);
    $canDelete = $editing && auth('admin')->user()->can('delete', $page);
    $zh = \App\Support\Locales::chineseEnabled();
    // 商品页、结账页和页脚按这些网址名称找政策页（Page::policyLinks / urlFor）
    $linkedSlug = $editing && in_array($page->slug, [Page::SHIPPING, Page::RETURNS, Page::PAYMENT, Page::PRIVACY, Page::TERMS], true);
    $slugHint = '网址里 /pages/ 后面的部分，例如 /pages/about-us。只能用英文字母、数字、- 和 _，不能和其他页面重复。留空时按英文标题自动生成（About Us → about-us）。'
        .($editing ? '改了以后旧网址会打不开。' : '')
        .($linkedSlug ? '商品页、结账页或页脚会按「'.$page->slug.'」自动链接到这个页面，改了以后那些链接不再显示。' : '');
@endphp
<x-layouts.admin :title="$editing ? '编辑页面' : '新建页面'">
    <form method="POST" action="{{ $editing ? route('admin.pages.update', $page) : route('admin.pages.store') }}" class="w-full space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑页面：'.($page->title_zh ?: $page->title) : '新建页面'" :back="route('admin.pages.index')"
                             description="关于我们、联系我们、配送和退换货政策这类独立页面，可以放到页脚或顶部导航里。">
            @if ($editing && $page->is_published)
                <x-slot:actions>
                    <a href="{{ route('pages.show', $page) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 在前台查看</a>
                </x-slot:actions>
            @endif
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">
            <x-admin.settings-panel title="页面内容" description="访客打开页面时看到的标题和正文。">
                <x-admin.settings-group number="1" title="基本信息">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="title" label="英文标题" :value="$page->title" required maxlength="255" placeholder="About Us" />
                        <x-admin.zh><x-admin.input name="title_zh" label="中文标题" :value="$page->title_zh" maxlength="255" hint="中文访客看到的标题；留空时显示英文标题。" /></x-admin.zh>
                        <x-admin.input name="slug" label="网址名称" :value="$page->slug" maxlength="255" class="font-mono" placeholder="about-us" :hint="$slugHint" />
                        <x-admin.select name="template" label="页面模板" :options="Page::TEMPLATES" :value="$page->template" required
                                        hint="联系我们模板会在正文下方显示留言表单和店铺设置里的邮箱、电话、地址。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="正文">
                    <div class="space-y-5">
                        <x-admin.rich-editor name="content" label="英文内容" :value="$page->content" required />
                        <x-admin.zh><x-admin.rich-editor name="content_zh" label="中文内容" :value="$page->content_zh" hint="中文访客看到的内容；留空时显示英文内容。" /></x-admin.zh>
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>

            <x-admin.settings-panel title="搜索引擎和显示设置">
                <x-admin.settings-group number="1" title="搜索引擎优化（SEO）"
                                        :description="'只给搜索引擎和浏览器看，不显示在页面正文里。SEO 标题显示在搜索结果和浏览器标签上，后面自动加上店铺名称，留空时用页面标题；SEO 描述是搜索结果里标题下面的一两句介绍，留空时用店铺名称；关键词留空就不加。'.($zh ? '中文访客看到中文的几项，中文留空时用英文的。' : '')">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="meta_title" label="SEO 标题（英文）" :value="$page->meta_title" maxlength="255" />
                        <x-admin.zh><x-admin.input name="meta_title_zh" label="SEO 标题（中文）" :value="$page->meta_title_zh" maxlength="255" /></x-admin.zh>
                        <x-admin.input name="meta_keywords" label="关键词（英文）" :value="$page->meta_keywords" maxlength="500" hint="多个用英文逗号分隔。" />
                        <x-admin.zh><x-admin.input name="meta_keywords_zh" label="关键词（中文）" :value="$page->meta_keywords_zh" maxlength="500" /></x-admin.zh>
                        <x-admin.textarea name="meta_description" label="SEO 描述（英文）" :value="$page->meta_description" rows="2" maxlength="500" />
                        <x-admin.zh><x-admin.textarea name="meta_description_zh" label="SEO 描述（中文）" :value="$page->meta_description_zh" rows="2" maxlength="500" /></x-admin.zh>
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="发布和显示位置">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.switch name="is_published" label="发布" hint="未发布的页面在前台打不开。" :checked="(bool) $page->is_published" />
                        <x-admin.switch name="show_in_header" label="在顶部导航显示" hint="默认排在顶部导航的博客后面，适合关于我们、联系我们。位置可以在 网站内容 → 导航菜单 里调整。" :checked="(bool) $page->show_in_header" />
                        <x-admin.switch name="show_in_footer" label="在页脚显示链接" :checked="(bool) $page->show_in_footer" />
                        <x-admin.select name="footer_group" label="页脚分栏" :options="Page::FOOTER_GROUPS" :value="$page->footer_group" required
                                        hint="页脚分三栏：客户服务、关于我们、政策条款。" />
                        <x-admin.input name="sort_order" label="排序" type="number" min="0" :value="$page->sort_order" hint="页脚和顶部导航里数字小的排在前面。" />
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </fieldset>

        <x-admin.form-actions :submit="$editing ? '保存修改' : '创建页面'" :cancel="route('admin.pages.index')" :readonly="$readonly"
                              :delete-form="$canDelete ? 'delete-page' : null" />
    </form>

    @if ($canDelete)
        <x-admin.delete-form id="delete-page" :action="route('admin.pages.destroy', $page)" title="删除页面" message="删除后指向这个页面的链接会打不开。" />
    @endif
</x-layouts.admin>
