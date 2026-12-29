@php
    $editing = $post->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $post);
    $canDelete = $editing && auth('admin')->user()->can('delete', $post);
    $englishFields = ['title', 'excerpt', 'content', 'meta_description'];
    $zh = \App\Support\Locales::chineseEnabled();
    $englishErrors = ! $zh || ($errors->hasAny($englishFields) && ! $errors->hasAny(array_map(fn ($f) => $f.'_zh', $englishFields)));
    $datetime = fn ($value) => $value?->format('Y-m-d\TH:i');
    $categoryOptions = $categories->mapWithKeys(fn ($c) => [$c->id => ($c->name_zh ?: $c->name).($c->is_active ? '' : '（已停用）')])->all();
    $title = $editing ? ($readonly ? '查看文章：' : '编辑文章：').($post->title_zh ?: $post->title) : '写文章';
@endphp
<x-layouts.admin :title="$editing ? '编辑文章' : '写文章'">
    <form method="POST" action="{{ $editing ? route('admin.blog-posts.update', $post) : route('admin.blog-posts.store') }}" class="w-full space-y-6"
          x-data="{ lang: @js($englishErrors ? 'en' : 'zh') }">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$title" :back="route('admin.blog-posts.index')">
            <x-slot:actions>
                @if ($canDelete)
                    <button type="submit" form="delete-blog-post" class="adm-btn adm-btn-secondary text-rose-600"><x-admin.icon name="trash" class="h-4 w-4" /> 删除</button>
                @endif
                @if ($editing && $post->isPublic() && Route::has('blog.show'))
                    <a href="{{ route('blog.show', $post) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 在前台查看</a>
                @endif
                @unless ($readonly)
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '保存文章' }}</button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">
            <div class="grid gap-6 xl:grid-cols-[1fr_340px]">
                <x-admin.card :padding="false">
                    <div @class(['flex gap-1 border-b border-slate-100 px-4 pt-3', 'hidden' => ! $zh]) role="tablist">
                        @foreach (['zh' => '中文', 'en' => 'English'] as $key => $tabLabel)
                            <button type="button" role="tab" :aria-selected="lang === '{{ $key }}'" @click="lang = '{{ $key }}'"
                                    class="-mb-px rounded-t-lg border-b-2 px-4 py-2 text-[13px] font-bold transition"
                                    :class="lang === '{{ $key }}' ? 'border-sky-600 text-sky-700' : 'border-transparent text-slate-500 hover:text-slate-800'">{{ $tabLabel }}</button>
                        @endforeach
                    </div>
                    <div class="space-y-5 p-6" x-show="lang === 'zh'" @if (! $zh) x-cloak @endif>
                        <x-admin.input name="title_zh" label="中文标题" :value="$post->title_zh" maxlength="255" />
                        <x-admin.textarea name="excerpt_zh" label="中文摘要" :value="$post->excerpt_zh" rows="2" maxlength="500" hint="显示在文章列表卡片上；留空时自动截取正文开头。" />
                        <x-admin.rich-editor name="content_zh" label="中文正文" :value="$post->content_zh" hint="中文访客看到的正文；留空时显示英文正文。" />
                        <x-admin.input name="meta_title_zh" label="SEO 标题（中文）" :value="$post->meta_title_zh" maxlength="255" />
                        <x-admin.input name="meta_keywords_zh" label="关键词（中文）" :value="$post->meta_keywords_zh" maxlength="500" />
                        <x-admin.textarea name="meta_description_zh" label="SEO 描述（中文）" :value="$post->meta_description_zh" rows="2" maxlength="500" />
                    </div>
                    <div class="space-y-5 p-6" x-show="lang === 'en'" @if ($zh) x-cloak @endif>
                        <x-admin.input name="title" label="英文标题" :value="$post->title" required maxlength="255" />
                        <x-admin.textarea name="excerpt" label="英文摘要" :value="$post->excerpt" rows="2" maxlength="500" />
                        <x-admin.rich-editor name="content" label="英文正文" :value="$post->content" required />
                        <x-admin.input name="meta_title" label="SEO 标题（英文）" :value="$post->meta_title" maxlength="255" hint="留空时用文章标题。" />
                        <x-admin.input name="meta_keywords" label="关键词（英文）" :value="$post->meta_keywords" maxlength="500" hint="多个用英文逗号分隔。" />
                        <x-admin.textarea name="meta_description" label="SEO 描述（英文）" :value="$post->meta_description" rows="2" maxlength="500" />
                    </div>
                </x-admin.card>

                <div class="space-y-6">
                    <x-admin.card title="发布设置">
                        <x-slot:actions>
                            @if ($editing)
                                <x-admin.badge :color="$post->statusColor()">{{ $post->statusLabel() }}</x-admin.badge>
                            @endif
                        </x-slot:actions>
                        <div class="space-y-5">
                            <x-admin.switch name="is_published" label="发布" hint="关闭时是草稿，前台看不到。" :checked="(bool) $post->is_published" />
                            <x-admin.input name="published_at" label="发布时间" type="datetime-local" :value="$datetime($post->published_at)"
                                           hint="填将来的时间就是定时发布，到点自动出现在前台；留空表示立即发布。时区 {{ config('app.timezone') }}。" />
                            <x-admin.select name="blog_category_id" label="分类" :options="$categoryOptions" :value="$post->blog_category_id" placeholder="未分类" />
                            <x-admin.input name="slug" label="URL 别名" :value="$post->slug" maxlength="255" class="font-mono" hint="文章地址是 /blog/别名；留空时根据英文标题生成。" />
                        </div>
                    </x-admin.card>

                    <x-admin.card title="相关商品" description="显示在文章底部，引导读者购买。前台只显示上架中的商品。">
                        <x-admin.combobox name="product_ids" :options="$productOptions" :value="$linkedProducts" multiple :max="App\Models\BlogPost::MAX_PRODUCTS"
                                          placeholder="搜索并选择商品" :hint="'最多 '.App\Models\BlogPost::MAX_PRODUCTS.' 个，按选择的顺序显示。'" />
                    </x-admin.card>

                    <x-admin.card title="封面图">
                        <x-admin.media-picker name="cover_image" :value="$post->cover_image" hint="显示在文章列表和文章顶部，建议横图 1200×630。" />
                    </x-admin.card>

                    @if ($editing)
                        <x-admin.card title="数据">
                            <dl class="grid grid-cols-2 gap-4 text-[13px]">
                                <div>
                                    <dt class="text-[11px] font-bold text-slate-400">浏览量</dt>
                                    <dd class="mt-0.5 font-mono text-xl font-extrabold text-slate-900">{{ number_format($post->view_count) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[11px] font-bold text-slate-400">最后修改</dt>
                                    <dd class="mt-1 text-slate-700">{{ $post->updated_at?->format('Y-m-d H:i') }}</dd>
                                </div>
                            </dl>
                            <p class="mt-3 text-[11px] text-slate-400">同一访客 24 小时内只计一次；搜索引擎爬虫和已登录的后台管理员不计。</p>
                        </x-admin.card>
                    @endif
                </div>
            </div>

            @unless ($readonly)
                <div class="flex justify-end gap-2">
                    <a href="{{ route('admin.blog-posts.index') }}" class="adm-btn adm-btn-secondary">取消</a>
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '保存文章' }}</button>
                </div>
            @endunless
        </fieldset>
    </form>

    @if ($canDelete)
        <form id="delete-blog-post" method="POST" action="{{ route('admin.blog-posts.destroy', $post) }}" x-data
              x-confirm="{ title: '删除文章', message: '删除后前台链接会打不开，浏览量也会一起删除。', danger: true }">
            @csrf
            @method('DELETE')
        </form>
    @endif
</x-layouts.admin>
