@php
    $editing = $post->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $post);
    $canDelete = $editing && auth('admin')->user()->can('delete', $post);
    $zh = \App\Support\Locales::chineseEnabled();
    $datetime = fn ($value) => $value?->format('Y-m-d\TH:i');
    $categoryOptions = $categories->mapWithKeys(fn ($c) => [$c->id => ($c->name_zh ?: $c->name).($c->is_active ? '' : '（已停用）')])->all();
    $title = $editing ? ($readonly ? '查看文章：' : '编辑文章：').($post->title_zh ?: $post->title) : '写文章';
    $slugHint = '网址里 /blog/ 后面的部分，例如 /blog/how-to-choose-pixel-pitch。只能用英文字母、数字、- 和 _，不能和其他文章重复。留空时按英文标题自动生成（How to Choose Pixel Pitch → how-to-choose-pixel-pitch）。'
        .($editing ? '改了以后旧网址会打不开。' : '');
@endphp
<x-layouts.admin :title="$editing ? '编辑文章' : '写文章'">
    <form method="POST" action="{{ $editing ? route('admin.blog-posts.update', $post) : route('admin.blog-posts.store') }}" class="w-full space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$title" :back="route('admin.blog-posts.index')"
                             description="文章显示在前台的博客栏目里，可以定时发布，文章底部可以推荐商品。">
            @if ($editing && $post->isPublic() && Route::has('blog.show'))
                <x-slot:actions>
                    <a href="{{ route('blog.show', $post) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 在前台查看</a>
                </x-slot:actions>
            @endif
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">
            <x-admin.settings-panel title="文章内容" description="访客在博客里看到的标题、摘要、正文、封面图和推荐商品。">
                <x-admin.settings-group number="1" title="基本信息">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="title" label="英文标题" :value="$post->title" required maxlength="255" placeholder="How to Choose Pixel Pitch" />
                        <x-admin.zh><x-admin.input name="title_zh" label="中文标题" :value="$post->title_zh" maxlength="255" hint="中文访客看到的标题；留空时显示英文标题。" /></x-admin.zh>
                        <x-admin.select name="blog_category_id" label="分类" :options="$categoryOptions" :value="$post->blog_category_id" placeholder="未分类" />
                        <x-admin.input name="slug" label="网址名称" :value="$post->slug" maxlength="255" class="font-mono" placeholder="how-to-choose-pixel-pitch" :hint="$slugHint" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="摘要和正文">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.textarea name="excerpt" label="英文摘要" :value="$post->excerpt" rows="2" maxlength="500" hint="显示在文章列表卡片上；留空时自动截取正文开头。" />
                        <x-admin.zh><x-admin.textarea name="excerpt_zh" label="中文摘要" :value="$post->excerpt_zh" rows="2" maxlength="500" hint="中文访客看到的摘要；留空时显示英文摘要。" /></x-admin.zh>
                        <x-admin.rich-editor name="content" label="英文正文" :value="$post->content" required class="sm:col-span-2" />
                        <x-admin.zh><x-admin.rich-editor name="content_zh" label="中文正文" :value="$post->content_zh" hint="中文访客看到的正文；留空时显示英文正文。" class="sm:col-span-2" /></x-admin.zh>
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="封面图">
                    <x-admin.media-picker name="cover_image" :value="$post->cover_image" hint="显示在文章列表和文章顶部，建议横图 1200×630。" />
                </x-admin.settings-group>

                <x-admin.settings-group number="4" title="相关商品" description="显示在文章底部，引导读者购买。前台只显示上架中的商品。">
                    <x-admin.combobox name="product_ids" :options="$productOptions" :value="$linkedProducts" multiple :max="App\Models\BlogPost::MAX_PRODUCTS"
                                      placeholder="搜索并选择商品" :hint="'最多 '.App\Models\BlogPost::MAX_PRODUCTS.' 个，按选择的顺序显示。'" />
                </x-admin.settings-group>
            </x-admin.settings-panel>

            <x-admin.settings-panel title="搜索引擎和发布设置">
                <x-admin.settings-group number="1" title="搜索引擎优化（SEO）"
                                        :description="'只给搜索引擎和浏览器看，不显示在文章里。SEO 标题显示在搜索结果和浏览器标签上，后面自动加上店铺名称，留空时用文章标题；SEO 描述是搜索结果里标题下面的一两句介绍，留空时用摘要（没有摘要时取正文开头）；关键词留空就不加。'.($zh ? '中文访客看到中文的几项，中文留空时用英文的。' : '')">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="meta_title" label="SEO 标题（英文）" :value="$post->meta_title" maxlength="255" />
                        <x-admin.zh><x-admin.input name="meta_title_zh" label="SEO 标题（中文）" :value="$post->meta_title_zh" maxlength="255" /></x-admin.zh>
                        <x-admin.input name="meta_keywords" label="关键词（英文）" :value="$post->meta_keywords" maxlength="500" hint="多个用英文逗号分隔。" />
                        <x-admin.zh><x-admin.input name="meta_keywords_zh" label="关键词（中文）" :value="$post->meta_keywords_zh" maxlength="500" /></x-admin.zh>
                        <x-admin.textarea name="meta_description" label="SEO 描述（英文）" :value="$post->meta_description" rows="2" maxlength="500" />
                        <x-admin.zh><x-admin.textarea name="meta_description_zh" label="SEO 描述（中文）" :value="$post->meta_description_zh" rows="2" maxlength="500" /></x-admin.zh>
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="发布设置">
                    @if ($editing)
                        <x-slot:actions>
                            <x-admin.badge :color="$post->statusColor()">{{ $post->statusLabel() }}</x-admin.badge>
                        </x-slot:actions>
                    @endif
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.switch name="is_published" label="发布" hint="关闭时是草稿，前台看不到。" :checked="(bool) $post->is_published" />
                        <x-admin.input name="published_at" label="发布时间" type="datetime-local" :value="$datetime($post->published_at)"
                                       hint="填将来的时间就是定时发布，到点自动出现在前台；留空表示立即发布。时区 {{ config('app.timezone') }}。" />
                    </div>
                </x-admin.settings-group>

                @if ($editing)
                    <x-admin.settings-group number="3" title="数据">
                        <dl class="grid gap-4 rounded-xl border border-slate-200 bg-white p-4 text-[13px] sm:grid-cols-2">
                            <div>
                                <dt class="text-[11px] font-bold text-slate-400">浏览量</dt>
                                <dd class="mt-0.5 font-mono text-xl font-extrabold text-slate-900">{{ number_format($post->view_count) }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11px] font-bold text-slate-400">最后修改</dt>
                                <dd class="mt-1 text-slate-700">{{ $post->updated_at?->format('Y-m-d H:i') }}</dd>
                            </div>
                        </dl>
                        <p class="adm-hint">同一访客 24 小时内只计一次；搜索引擎爬虫和已登录的后台管理员不计。</p>
                    </x-admin.settings-group>
                @endif
            </x-admin.settings-panel>
        </fieldset>

        <x-admin.form-actions :submit="$editing ? '保存修改' : '保存文章'" :cancel="route('admin.blog-posts.index')" :readonly="$readonly"
                              :delete-form="$canDelete ? 'delete-blog-post' : null" />
    </form>

    @if ($canDelete)
        <x-admin.delete-form id="delete-blog-post" :action="route('admin.blog-posts.destroy', $post)" title="删除文章" message="删除后前台链接会打不开，浏览量也会一起删除。" />
    @endif
</x-layouts.admin>
