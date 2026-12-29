<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\TogglesFields;
use App\Http\Requests\Admin\BlogCategoryRequest;
use App\Models\BlogCategory;
use App\Support\Admin\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 博客分类（一级）。删除分类后，它的文章变成未分类。
 */
class BlogCategoryController extends AdminController
{
    use TogglesFields;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', BlogCategory::class);

        $list = ListQuery::for(BlogCategory::query()->withCount('posts'), $request)
            ->search(['name', 'name_zh', 'slug'])
            ->filter('active', fn (Builder $q, mixed $v) => $q->where('is_active', $v === 'yes'))
            ->sorts(['sort' => 'sort_order', 'name' => 'name', 'posts' => 'posts_count'], default: 'sort');

        return view('admin.blog-categories.index', [
            'categories' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', BlogCategory::class);

        return view('admin.blog-categories.form', ['category' => new BlogCategory(['is_active' => true, 'sort_order' => 0])]);
    }

    public function store(BlogCategoryRequest $request): RedirectResponse
    {
        $category = BlogCategory::query()->create($request->categoryData());

        return redirect()->route('admin.blog-categories.index')->with('success', "已添加博客分类「{$category->name}」。");
    }

    public function edit(BlogCategory $blogCategory): View
    {
        $this->authorize('view', $blogCategory);

        return view('admin.blog-categories.form', ['category' => $blogCategory->loadCount('posts')]);
    }

    public function update(BlogCategoryRequest $request, BlogCategory $blogCategory): RedirectResponse
    {
        $blogCategory->update($request->categoryData());

        return redirect()->route('admin.blog-categories.edit', $blogCategory)->with('success', '博客分类已保存。');
    }

    public function toggle(Request $request, BlogCategory $blogCategory): JsonResponse
    {
        $this->authorize('update', $blogCategory);

        return $this->toggleField($request, $blogCategory, ['is_active']);
    }

    public function destroy(BlogCategory $blogCategory): RedirectResponse
    {
        $this->authorize('delete', $blogCategory);

        $count = $blogCategory->posts()->count();
        $blogCategory->delete();

        return redirect()->route('admin.blog-categories.index')->with('success', $count > 0
            ? "博客分类已删除，{$count} 篇文章变成了未分类。"
            : '博客分类已删除。');
    }
}
