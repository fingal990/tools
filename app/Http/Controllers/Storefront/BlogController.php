<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Services\Blog\PostViewCounter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * 前台博客：全部文章、分类页和文章页。只显示已发布且发布时间已到的文章。
 */
class BlogController extends Controller
{
    private const PER_PAGE = 12;

    public function index(): View
    {
        return view('storefront.blog.index', [
            'posts' => $this->posts()->paginate(self::PER_PAGE),
            'categories' => $this->categories(),
            'current' => null,
        ]);
    }

    public function category(BlogCategory $category): View
    {
        abort_unless($category->is_active, 404);

        return view('storefront.blog.index', [
            'posts' => $this->posts()->where('blog_category_id', $category->id)->paginate(self::PER_PAGE),
            'categories' => $this->categories(),
            'current' => $category,
        ]);
    }

    public function show(Request $request, BlogPost $post, PostViewCounter $views): View
    {
        abort_unless($post->isPublic(), 404);

        $views->record($post, $request);
        $post->load('category');

        return view('storefront.blog.show', [
            'post' => $post,
            'products' => $post->products()->active()->with('variants')->get(),
            'content' => Str::sanitizeHtml((string) ($post->localized('content') ?? '')),
        ]);
    }

    /**
     * @return Builder<BlogPost>
     */
    private function posts()
    {
        return BlogPost::query()->published()->with('category')->latest('published_at')->latest('id');
    }

    /**
     * 分类标签：只列出启用、并且有已发布文章的分类。
     *
     * @return Collection<int, BlogCategory>
     */
    private function categories(): Collection
    {
        return BlogCategory::query()->active()->whereHas('posts', fn ($q) => $q->published())->ordered()->get();
    }
}
