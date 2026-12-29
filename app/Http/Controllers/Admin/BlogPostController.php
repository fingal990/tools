<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\BlogPostRequest;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Product;
use App\Support\Admin\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 博客文章：草稿、定时发布、已发布。
 */
class BlogPostController extends AdminController
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', BlogPost::class);

        $list = ListQuery::for(BlogPost::query()->with('category'), $request)
            ->search(['title', 'title_zh', 'slug'])
            ->filter('status', fn (Builder $q, mixed $v) => match ($v) {
                'draft' => $q->drafts(),
                'scheduled' => $q->scheduled(),
                'published' => $q->published(),
                default => null,
            })
            ->filter('category', fn (Builder $q, mixed $v) => $v === 'none' ? $q->whereNull('blog_category_id') : $q->where('blog_category_id', (int) $v))
            ->sorts([
                // 草稿没有发布时间，按发布时间倒序时排在最前面（新写的稿子最容易找到）
                'published' => fn (Builder $q, string $dir) => $q->orderByRaw('published_at is null '.($dir === 'desc' ? 'desc' : 'asc'))->orderBy('published_at', $dir),
                'views' => 'view_count',
                'created' => 'created_at',
                'title' => 'title',
            ], default: 'published', defaultDirection: 'desc');

        return view('admin.blog-posts.index', [
            'posts' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'categories' => BlogCategory::query()->ordered()->get(),
            'counts' => [
                'all' => BlogPost::query()->count(),
                'published' => BlogPost::query()->published()->count(),
                'scheduled' => BlogPost::query()->scheduled()->count(),
                'draft' => BlogPost::query()->drafts()->count(),
            ],
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', BlogPost::class);

        return $this->form(new BlogPost(['is_published' => false]));
    }

    public function store(BlogPostRequest $request): RedirectResponse
    {
        $post = DB::transaction(function () use ($request): BlogPost {
            $post = BlogPost::query()->create($request->postData());
            $post->products()->sync($request->productSync());

            return $post;
        });

        return redirect()->route('admin.blog-posts.edit', $post)->with('success', $this->savedMessage($post, '文章已创建'));
    }

    public function edit(BlogPost $blogPost): View
    {
        $this->authorize('view', $blogPost);

        return $this->form($blogPost->load('products'));
    }

    public function update(BlogPostRequest $request, BlogPost $blogPost): RedirectResponse
    {
        DB::transaction(function () use ($request, $blogPost): void {
            $blogPost->update($request->postData());
            $blogPost->products()->sync($request->productSync());
        });

        return redirect()->route('admin.blog-posts.edit', $blogPost)->with('success', $this->savedMessage($blogPost, '文章已保存'));
    }

    public function destroy(BlogPost $blogPost): RedirectResponse
    {
        $this->authorize('delete', $blogPost);

        $blogPost->delete();

        return redirect()->route('admin.blog-posts.index')->with('success', '文章已删除。');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', BlogPost::class);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        $count = 0;
        BlogPost::query()->whereKey($ids)->get()->each(function (BlogPost $post) use (&$count): void {
            $post->delete();
            $count++;
        });

        return redirect()->route('admin.blog-posts.index')->with('success', "已删除 {$count} 篇文章。");
    }

    /**
     * 关联商品的选项：上架中的商品，加上文章已经关联、但现在下架的商品（不然保存时会被悄悄去掉）。
     */
    private function form(BlogPost $post): View
    {
        $linked = $post->exists ? $post->products->pluck('id')->all() : [];

        $products = Product::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $linked))
            ->orderBy('name')
            ->get(['id', 'name', 'name_zh', 'sku', 'is_active']);

        return view('admin.blog-posts.form', [
            'post' => $post,
            'categories' => BlogCategory::query()->ordered()->get(),
            'productOptions' => $products->mapWithKeys(fn (Product $p) => [
                $p->id => ($p->name_zh ?: $p->name).($p->sku ? "（{$p->sku}）" : '').($p->is_active ? '' : ' · 已下架'),
            ])->all(),
            'linkedProducts' => $linked,
        ]);
    }

    private function savedMessage(BlogPost $post, string $prefix): string
    {
        return match ($post->status()) {
            'draft' => "{$prefix}（草稿，前台看不到）。",
            'scheduled' => "{$prefix}，将在 {$post->published_at->format('Y-m-d H:i')} 自动发布。",
            'published' => "{$prefix}并已发布。",
        };
    }
}
