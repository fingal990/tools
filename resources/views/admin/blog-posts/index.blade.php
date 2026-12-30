@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\BlogPost::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\BlogPost::class);
    $canBulk = $canDelete;
@endphp
<x-layouts.admin title="博客文章">
    <div class="w-full space-y-6">
        <x-admin.page-header title="博客文章" description="写选购指南、安装教程和店铺新闻。发布时间填将来的时间，到点后自动出现在前台。">
            <x-slot:actions>
                @if (Route::has('blog.index'))
                    <a href="{{ route('blog.index') }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 前台博客</a>
                @endif
                @can('create', App\Models\BlogPost::class)
                    <a href="{{ route('admin.blog-posts.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 写文章</a>
                @endcan
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.tabs param="status" :tabs="[
            'all' => ['全部', $counts['all']],
            'published' => ['已发布', $counts['published']],
            'scheduled' => ['定时发布', $counts['scheduled']],
            'draft' => ['草稿', $counts['draft']],
        ]" />

        <x-admin.filter-bar placeholder="搜索文章标题或 URL 别名…" :keep="['status']" :filters="['category']">
            <select name="category" class="adm-input w-auto min-w-[160px]" onchange="this.form.submit()" aria-label="分类">
                <option value="">全部分类</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(request('category') === (string) $category->id)>{{ $category->name_zh ?: $category->name }}</option>
                @endforeach
                <option value="none" @selected(request('category') === 'none')>未分类</option>
            </select>
        </x-admin.filter-bar>

        <div x-data="adminBulk(@js($posts->pluck('id')))">
            <x-admin.table :paginator="$posts" empty="还没有文章" empty-hint="文章发布后显示在前台的博客栏目里。">
                <x-slot:emptyAction>
                    @can('create', App\Models\BlogPost::class)
                        <a href="{{ route('admin.blog-posts.create') }}" class="adm-btn adm-btn-primary"><x-admin.icon name="plus" class="h-4 w-4" /> 写第一篇文章</a>
                    @endcan
                </x-slot:emptyAction>
                <x-slot:toolbar>
                    @if ($canBulk)
                        <x-admin.bulk-bar :delete="route('admin.blog-posts.bulk-destroy')" label="篇文章" confirm="删除后前台链接会打不开。" />
                    @endif
                </x-slot:toolbar>
                <x-slot:head>
                    @if ($canBulk)
                        <th class="w-10"><input type="checkbox" @change="toggleAll()" :checked="allSelected" aria-label="全选"></th>
                    @endif
                    <th><x-admin.sort-link column="title" label="文章" :current="$sort" /></th>
                    <th>分类</th>
                    <th>状态</th>
                    <th class="text-right"><x-admin.sort-link column="views" label="浏览量" :current="$sort" /></th>
                    <th><x-admin.sort-link column="published" label="发布时间" :current="$sort" /></th>
                    <th class="w-28 text-right">操作</th>
                </x-slot:head>
                @foreach ($posts as $post)
                    <tr>
                        @if ($canBulk)
                            <td><input type="checkbox" x-model.number="selected" value="{{ $post->id }}" aria-label="选择 {{ $post->title }}"></td>
                        @endif
                        <td>
                            <a href="{{ route('admin.blog-posts.edit', $post) }}" class="flex items-center gap-3">
                                <span class="flex h-11 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 ring-1 ring-slate-200">
                                    @if ($post->cover_image)
                                        <img src="{{ Storage::disk('public')->url($post->cover_image) }}" alt="" class="h-full w-full object-cover" loading="lazy">
                                    @else
                                        <x-admin.icon name="doc" class="h-4 w-4 text-slate-300" />
                                    @endif
                                </span>
                                <span class="min-w-0">
                                    <span class="block max-w-md truncate font-bold text-slate-800 hover:text-sky-700">{{ $post->title_zh ?: $post->title }}</span>
                                    <span class="block max-w-md truncate font-mono text-[11px] text-slate-400">/blog/{{ $post->slug }}</span>
                                </span>
                            </a>
                        </td>
                        <td>
                            @if ($post->category)
                                <span class="text-slate-700">{{ $post->category->name_zh ?: $post->category->name }}</span>
                            @else
                                <span class="text-slate-400">未分类</span>
                            @endif
                        </td>
                        <td><x-admin.badge :color="$post->statusColor()">{{ $post->statusLabel() }}</x-admin.badge></td>
                        <td class="text-right font-mono">{{ number_format($post->view_count) }}</td>
                        <td class="text-slate-500">
                            @if ($post->published_at)
                                <span @class(['text-amber-700' => $post->status() === 'scheduled'])>{{ $post->published_at->format('Y-m-d H:i') }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                @if ($post->isPublic() && Route::has('blog.show'))
                                    <a href="{{ route('blog.show', $post) }}" target="_blank" rel="noopener" class="adm-icon-btn" title="在前台查看" aria-label="在前台查看"><x-admin.icon name="external" class="h-4 w-4" /></a>
                                @endif
                                <x-admin.edit-link :href="route('admin.blog-posts.edit', $post)" :editable="$canUpdate" />
                                @if ($canDelete)
                                    <x-admin.delete-button :action="route('admin.blog-posts.destroy', $post)" title="删除文章" :message="'删除「'.($post->title_zh ?: $post->title).'」。前台链接会打不开。'" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        </div>
    </div>
</x-layouts.admin>
