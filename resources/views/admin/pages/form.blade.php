@php
    $editing = $page->exists;
    $readonly = $page->exists && ! auth('admin')->user()->can('update', $page);
    $zh = \App\Support\Locales::chineseEnabled();
    $englishErrors = ! $zh || ($errors->hasAny(['title', 'content', 'meta_description']) && ! $errors->hasAny(['title_zh', 'content_zh', 'meta_description_zh']));
@endphp
<x-layouts.admin :title="$editing ? '编辑页面' : '新建页面'">
    <form method="POST" action="{{ $editing ? route('admin.pages.update', $page) : route('admin.pages.store') }}" class="w-full space-y-6"
          x-data="{ lang: @js($englishErrors ? 'en' : 'zh') }">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif


        <x-admin.page-header :title="$editing ? '编辑页面：'.($page->title_zh ?: $page->title) : '新建页面'" :back="route('admin.pages.index')">
            <x-slot:actions>
                @if ($editing && auth('admin')->user()->can('delete', $page))
                    <button type="submit" form="delete-page" class="adm-btn adm-btn-secondary text-rose-600"><x-admin.icon name="trash" class="h-4 w-4" /> 删除</button>
                @endif
                @if ($editing && $page->is_published)
                    <a href="{{ route('pages.show', $page) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 在前台查看</a>
                @endif
                @unless ($readonly)
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '创建页面' }}</button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">

        <div class="grid gap-6 xl:grid-cols-[1fr_320px]">
            <x-admin.card :padding="false">
                <div @class(['flex gap-1 border-b border-slate-100 px-4 pt-3', 'hidden' => ! $zh]) role="tablist">
                    @foreach (['zh' => '中文', 'en' => 'English'] as $key => $tabLabel)
                        <button type="button" role="tab" :aria-selected="lang === '{{ $key }}'" @click="lang = '{{ $key }}'"
                                class="-mb-px rounded-t-lg border-b-2 px-4 py-2 text-[13px] font-bold transition"
                                :class="lang === '{{ $key }}' ? 'border-sky-600 text-sky-700' : 'border-transparent text-slate-500 hover:text-slate-800'">{{ $tabLabel }}</button>
                    @endforeach
                </div>
                <div class="space-y-5 p-6" x-show="lang === 'zh'" @if (! $zh) x-cloak @endif>
                    <x-admin.input name="title_zh" label="中文标题" :value="$page->title_zh" maxlength="255" />
                    <x-admin.rich-editor name="content_zh" label="中文内容" :value="$page->content_zh" hint="中文访客看到的内容；留空时显示英文内容。" />
                    <x-admin.input name="meta_title_zh" label="SEO 标题（中文）" :value="$page->meta_title_zh" maxlength="255" />
                    <x-admin.input name="meta_keywords_zh" label="关键词（中文）" :value="$page->meta_keywords_zh" maxlength="500" />
                    <x-admin.textarea name="meta_description_zh" label="SEO 描述（中文）" :value="$page->meta_description_zh" rows="2" maxlength="500" />
                </div>
                <div class="space-y-5 p-6" x-show="lang === 'en'" @if ($zh) x-cloak @endif>
                    <x-admin.input name="title" label="英文标题" :value="$page->title" required maxlength="255" />
                    <x-admin.rich-editor name="content" label="英文内容" :value="$page->content" required />
                    <x-admin.input name="meta_title" label="SEO 标题（英文）" :value="$page->meta_title" maxlength="255" hint="留空时用页面标题。" />
                    <x-admin.input name="meta_keywords" label="关键词（英文）" :value="$page->meta_keywords" maxlength="500" hint="多个用英文逗号分隔。" />
                    <x-admin.textarea name="meta_description" label="SEO 描述（英文）" :value="$page->meta_description" rows="2" maxlength="500" />
                </div>
            </x-admin.card>

            <div class="space-y-6">
                <x-admin.card title="发布设置">
                    <div class="space-y-5">
                        <x-admin.switch name="is_published" label="发布" hint="未发布的页面在前台打不开。" :checked="(bool) $page->is_published" />
                        <x-admin.switch name="show_in_footer" label="在页脚显示链接" :checked="(bool) $page->show_in_footer" />
                        <x-admin.select name="footer_group" label="页脚分栏" :options="App\Models\Page::FOOTER_GROUPS" :value="$page->footer_group" required
                                        hint="页脚分三栏：客户服务、关于我们、政策条款。" />
                        <x-admin.switch name="show_in_header" label="在顶部导航显示" hint="显示在店铺顶部「博客」旁边，适合关于我们、联系我们。" :checked="(bool) $page->show_in_header" />
                        <x-admin.select name="template" label="页面模板" :options="App\Models\Page::TEMPLATES" :value="$page->template" required
                                        hint="联系我们模板会在正文下方显示留言表单和店铺设置里的邮箱、电话、地址。" />
                        <x-admin.input name="slug" label="URL 别名" :value="$page->slug" maxlength="255" hint="页面地址是 /pages/别名；留空时根据英文标题生成。" class="font-mono" />
                        <x-admin.input name="sort_order" label="排序" type="number" min="0" :value="$page->sort_order" hint="页脚里数字小的排在前面。" />
                    </div>
                </x-admin.card>
            </div>
        </div>
        </fieldset>
    </form>

    @if ($editing && auth('admin')->user()->can('delete', $page))
        <form id="delete-page" method="POST" action="{{ route('admin.pages.destroy', $page) }}" x-data
              x-confirm="{ title: '删除页面', message: '删除后指向这个页面的链接会打不开。', danger: true }">
            @csrf
            @method('DELETE')
        </form>
    @endif
</x-layouts.admin>
