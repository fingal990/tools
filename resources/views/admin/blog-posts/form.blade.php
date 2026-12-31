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
    // 和文章列表的状态列一致（草稿 / 定时发布 / 已发布）
    $statusColor = $editing ? ['gray' => 'slate', 'warning' => 'amber', 'success' => 'emerald'][$post->statusColor()] : null;
@endphp
<x-layouts.admin :title="$editing ? '编辑文章' : '写文章'">
    <x-admin.edit-page :title="$title"
                       description="文章显示在前台的博客栏目里，可以定时发布，文章底部可以推荐商品。"
                       :back="route('admin.blog-posts.index')"
                       :action="$editing ? route('admin.blog-posts.update', $post) : route('admin.blog-posts.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :submit="$editing ? '保存修改' : '保存文章'"
                       :status="$editing ? $post->statusLabel() : null" :status-color="$statusColor"
                       :delete-form="$canDelete ? 'delete-blog-post' : null" delete-label="删除文章">
        <x-admin.form-section icon="doc" title="基本信息" en="Basic Info" required>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="title" label="英文标题" en="English Title" :value="$post->title" required maxlength="255" placeholder="How to Choose Pixel Pitch" />
                <x-admin.zh><x-admin.input name="title_zh" label="中文标题" en="Chinese Title" :value="$post->title_zh" maxlength="255" hint="中文访客看到的标题；留空时显示英文标题。" /></x-admin.zh>
                <x-admin.select name="blog_category_id" label="分类" en="Category" :options="$categoryOptions" :value="$post->blog_category_id" placeholder="未分类" />
                <x-admin.input name="slug" label="网址名称" en="URL Slug" :value="$post->slug" maxlength="255" class="font-mono" placeholder="how-to-choose-pixel-pitch" :hint="$slugHint" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="pencil" tone="indigo" title="摘要和正文" en="Excerpt & Content" langs required>
            {{-- x-admin.rich-editor 没有 en：标签写在外面的 x-admin.field 上，编辑器自己输出提示和错误 --}}
            <x-admin.lang-pane lang="en" class="space-y-5">
                <x-admin.textarea name="excerpt" label="摘要" en="Excerpt" :value="$post->excerpt" rows="2" maxlength="500" hint="显示在文章列表卡片上；留空时自动截取正文开头。" />
                <x-admin.field label="正文" en="Content" required>
                    <x-admin.rich-editor name="content" :value="$post->content" />
                </x-admin.field>
            </x-admin.lang-pane>
            <x-admin.lang-pane lang="zh" class="space-y-5">
                <x-admin.textarea name="excerpt_zh" label="摘要" en="Excerpt" :value="$post->excerpt_zh" rows="2" maxlength="500" hint="中文访客看到的摘要；留空时显示英文摘要。" />
                <x-admin.field label="正文" en="Content">
                    <x-admin.rich-editor name="content_zh" :value="$post->content_zh" hint="中文访客看到的正文；留空时显示英文正文。" />
                </x-admin.field>
            </x-admin.lang-pane>
        </x-admin.form-section>

        <x-admin.form-section icon="photo" tone="amber" title="封面图" en="Cover Image">
            <x-admin.media-picker name="cover_image" :value="$post->cover_image" hint="显示在文章列表和文章顶部，建议横图 1200×630。" />
        </x-admin.form-section>

        <x-admin.form-section icon="bag" tone="violet" title="相关商品" en="Related Products" description="显示在文章底部，引导读者购买。前台只显示上架中的商品。">
            <x-admin.combobox name="product_ids" :options="$productOptions" :value="$linkedProducts" multiple :max="App\Models\BlogPost::MAX_PRODUCTS"
                              placeholder="搜索并选择商品" :hint="'最多 '.App\Models\BlogPost::MAX_PRODUCTS.' 个，按选择的顺序显示。'" />
        </x-admin.form-section>

        <x-admin.form-section icon="search" tone="emerald" title="搜索引擎优化" en="SEO" langs
                              :description="'只给搜索引擎和浏览器看，不显示在文章里。SEO 标题显示在搜索结果和浏览器标签上，后面自动加上店铺名称，留空时用文章标题；SEO 描述是搜索结果里标题下面的一两句介绍，留空时用摘要（没有摘要时取正文开头）；关键词留空就不加。'.($zh ? '中文访客看到中文的几项，中文留空时用英文的。' : '')">
            @foreach (['en' => '', 'zh' => '_zh'] as $lang => $suffix)
                <x-admin.lang-pane :lang="$lang" class="grid gap-5 sm:grid-cols-2">
                    <x-admin.input :name="'meta_title'.$suffix" label="SEO 标题" en="SEO Title" :value="$post->{'meta_title'.$suffix}" maxlength="255" />
                    <x-admin.input :name="'meta_keywords'.$suffix" label="SEO 关键词" en="Meta Keywords" :value="$post->{'meta_keywords'.$suffix}" maxlength="500" hint="多个用英文逗号分隔。" />
                    <x-admin.textarea :name="'meta_description'.$suffix" label="SEO 描述" en="Meta Description" :value="$post->{'meta_description'.$suffix}" rows="2" maxlength="500" wrapper-class="sm:col-span-2" />
                </x-admin.lang-pane>
            @endforeach
        </x-admin.form-section>

        <x-slot:publish>
            <x-admin.switch name="is_published" label="发布" en="Published" hint="关闭时是草稿，前台看不到。" :checked="(bool) $post->is_published" />
            <x-admin.input name="published_at" label="发布时间" en="Publish Time" type="datetime-local" :value="$datetime($post->published_at)"
                           hint="填将来的时间就是定时发布，到点自动出现在前台；留空表示立即发布。时区 {{ config('app.timezone') }}。" />
        </x-slot:publish>

        @if ($editing)
            <x-slot:aside>
                <x-admin.side-card title="数据">
                    <dl class="grid grid-cols-2 gap-4">
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">浏览量</dt>
                            <dd class="mt-0.5 font-mono text-xl font-extrabold text-slate-900">{{ number_format($post->view_count) }}</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">最后修改</dt>
                            <dd class="mt-1.5 text-[13px] text-slate-700">{{ $post->updated_at?->format('Y-m-d H:i') }}</dd>
                        </div>
                    </dl>
                    <p>同一访客 24 小时内只计一次；搜索引擎爬虫和已登录的后台管理员不计。</p>
                </x-admin.side-card>

                @if ($post->isPublic() && Route::has('blog.show'))
                    <x-admin.side-card title="前台直达链接" variant="muted" :links="[['文章页', route('blog.show', $post)]]" />
                @endif
            </x-slot:aside>
        @endif
    </x-admin.edit-page>

    @if ($canDelete)
        <x-admin.delete-form id="delete-blog-post" :action="route('admin.blog-posts.destroy', $post)" title="删除文章" message="删除后前台链接会打不开，浏览量也会一起删除。" />
    @endif
</x-layouts.admin>
