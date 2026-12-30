@php
    $editing = $case->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $case);
    $canDelete = $editing && auth('admin')->user()->can('delete', $case);
    $zh = \App\Support\Locales::chineseEnabled();
    $englishErrors = ! $zh || $errors->hasAny(['title', 'summary', 'content']);
@endphp
<x-layouts.admin :title="$editing ? '编辑工程案例' : '新增工程案例'">
    @if ($canDelete)
        <form id="delete-case" method="POST" action="{{ route('admin.project-cases.destroy', $case) }}" x-data
              x-confirm="{ title: '删除工程案例', message: '删除后前台链接会打不开。', danger: true }">
            @csrf
            @method('DELETE')
        </form>
    @endif

    <form method="POST" action="{{ $editing ? route('admin.project-cases.update', $case) : route('admin.project-cases.store') }}" class="w-full space-y-6"
          x-data="{ lang: @js($englishErrors ? 'en' : 'zh') }">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑工程案例：'.($case->title_zh ?: $case->title) : '新增工程案例'" :back="route('admin.project-cases.index')">
            <x-slot:actions>
                @if ($canDelete)
                    <button type="submit" form="delete-case" class="adm-btn adm-btn-secondary text-rose-600"><x-admin.icon name="trash" class="h-4 w-4" /> 删除</button>
                @endif
                @if ($editing && $case->is_active && Route::has('projects.show'))
                    <a href="{{ route('projects.show', $case) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 在前台查看</a>
                @endif
                @unless ($readonly)
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '添加案例' }}</button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">
            <div class="grid gap-6 xl:grid-cols-[1fr_340px]">
                <div class="min-w-0 space-y-6">
                    <x-admin.card :padding="false">
                        <div @class(['flex gap-1 border-b border-slate-100 px-4 pt-3', 'hidden' => ! $zh]) role="tablist">
                            @foreach (['zh' => '中文', 'en' => 'English'] as $key => $tabLabel)
                                <button type="button" role="tab" :aria-selected="lang === '{{ $key }}'" @click="lang = '{{ $key }}'"
                                        class="-mb-px rounded-t-lg border-b-2 px-4 py-2 text-[13px] font-bold transition"
                                        :class="lang === '{{ $key }}' ? 'border-sky-600 text-sky-700' : 'border-transparent text-slate-500 hover:text-slate-800'">{{ $tabLabel }}</button>
                            @endforeach
                        </div>
                        <div class="space-y-5 p-6" x-show="lang === 'zh'" @if (! $zh) x-cloak @endif>
                            <x-admin.input name="title_zh" label="中文标题" :value="$case->title_zh" maxlength="255" />
                            <x-admin.textarea name="summary_zh" label="中文摘要" :value="$case->summary_zh" rows="2" maxlength="1000" />
                            <x-admin.rich-editor name="content_zh" label="中文正文" :value="$case->content_zh" />
                        </div>
                        <div class="space-y-5 p-6" x-show="lang === 'en'" @if ($zh) x-cloak @endif>
                            <x-admin.input name="title" label="英文标题" :value="$case->title" required maxlength="255" placeholder="Outdoor P3.91 rental screen for a music festival" />
                            <x-admin.textarea name="summary" label="英文摘要" :value="$case->summary" rows="2" maxlength="1000" hint="显示在案例列表卡片上；留空时截取正文开头。" />
                            <x-admin.rich-editor name="content" label="英文正文" :value="$case->content" hint="项目背景、安装环境、客户反馈等。" />
                        </div>
                    </x-admin.card>

                    <x-admin.card title="项目图集" description="第一张是主图（没有单独上传封面时也作为封面）。最多 {{ App\Models\ProjectCase::MAX_IMAGES }} 张。">
                        <x-admin.media-picker name="images" :value="$case->images ?? []" multiple :max="App\Models\ProjectCase::MAX_IMAGES" alt-name="image_alts" :alts="$case->image_alts ?? []" />
                    </x-admin.card>

                    <x-admin.card title="SEO" description="留空时用标题和摘要。">
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-admin.input name="meta_title" label="SEO 标题（英文）" :value="$case->meta_title" maxlength="255" />
                            <x-admin.zh><x-admin.input name="meta_title_zh" label="SEO 标题（中文）" :value="$case->meta_title_zh" maxlength="255" /></x-admin.zh>
                            <x-admin.input name="meta_keywords" label="关键词（英文）" :value="$case->meta_keywords" maxlength="500" hint="多个用英文逗号分隔。" />
                            <x-admin.zh><x-admin.input name="meta_keywords_zh" label="关键词（中文）" :value="$case->meta_keywords_zh" maxlength="500" /></x-admin.zh>
                            <x-admin.textarea name="meta_description" label="SEO 描述（英文）" :value="$case->meta_description" rows="2" maxlength="500" />
                            <x-admin.zh><x-admin.textarea name="meta_description_zh" label="SEO 描述（中文）" :value="$case->meta_description_zh" rows="2" maxlength="500" /></x-admin.zh>
                        </div>
                    </x-admin.card>
                </div>

                <div class="space-y-6">
                    <x-admin.card title="显示设置">
                        <div class="space-y-5">
                            <x-admin.switch name="is_active" label="在前台显示" :checked="(bool) $case->is_active" />
                            <x-admin.switch name="is_featured" label="首页推荐" :checked="(bool) $case->is_featured" />
                            <x-admin.input name="sort_order" label="排序" type="number" min="0" :value="$case->sort_order ?? 0" hint="数字小的排在前面。" />
                            <x-admin.input name="slug" label="URL 别名" :value="$case->slug" maxlength="255" class="font-mono" hint="案例地址是 /projects/别名；留空时根据英文标题生成。" />
                        </div>
                    </x-admin.card>

                    <x-admin.card title="项目信息">
                        <div class="space-y-5">
                            <x-admin.input name="application" label="应用场景（英文）" :value="$case->application" maxlength="60" list="case-applications" hint="前台按它分组筛选。" />
                            <datalist id="case-applications">
                                @foreach (App\Models\ProjectCase::APPLICATIONS as $application)
                                    <option value="{{ $application }}"></option>
                                @endforeach
                            </datalist>
                            <x-admin.input name="screen_spec" label="屏幕规格（英文）" :value="$case->screen_spec" maxlength="255" placeholder="P3.91 outdoor rental, 6 m × 3.5 m" />
                            <x-admin.input name="location" label="地点（英文）" :value="$case->location" maxlength="150" placeholder="Dubai" />
                            <x-admin.select name="country" label="国家/地区" :options="config('countries')" :value="$case->country" placeholder="未设置" />
                            <x-admin.input name="year" label="年份" type="number" min="1990" max="2100" :value="$case->year" />
                            <x-admin.media-picker name="cover" label="封面图（可选）" :value="$case->cover" hint="留空时用图集第一张。" />
                        </div>
                    </x-admin.card>

                    <x-admin.card title="相关商品" description="显示在案例页底部。前台只显示上架中的商品。">
                        <x-admin.combobox name="product_ids" :options="$productOptions" :value="$linkedProducts" multiple :max="App\Models\ProjectCase::MAX_PRODUCTS"
                                          placeholder="搜索并选择商品" :hint="'最多 '.App\Models\ProjectCase::MAX_PRODUCTS.' 个，按选择的顺序显示。'" />
                    </x-admin.card>
                </div>
            </div>
        </fieldset>
    </form>
</x-layouts.admin>
