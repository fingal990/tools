<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\TogglesFields;
use App\Http\Requests\Admin\PageRequest;
use App\Models\Page;
use App\Support\Admin\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 内容页面（关于我们、隐私政策、配送说明……）。保存后页脚链接缓存由 Page 模型事件清除。
 */
class PageController extends AdminController
{
    use TogglesFields;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Page::class);

        $list = ListQuery::for(Page::query(), $request)
            ->search(['title', 'title_zh', 'slug'])
            ->sorts(['sort' => 'sort_order', 'title' => 'title', 'updated' => 'updated_at'], default: 'sort');

        return view('admin.pages.index', [
            'pages' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Page::class);

        return view('admin.pages.form', ['page' => new Page(['is_published' => true, 'sort_order' => 0])]);
    }

    public function store(PageRequest $request): RedirectResponse
    {
        $page = Page::query()->create($request->pageData());

        return redirect()->route('admin.pages.edit', $page)->with('success', '页面已创建。');
    }

    public function edit(Page $page): View
    {
        $this->authorize('view', $page);

        return view('admin.pages.form', ['page' => $page]);
    }

    public function update(PageRequest $request, Page $page): RedirectResponse
    {
        $page->update($request->pageData());

        return redirect()->route('admin.pages.edit', $page)->with('success', '页面已保存。');
    }

    public function toggle(Request $request, Page $page): JsonResponse
    {
        $this->authorize('update', $page);

        return $this->toggleField($request, $page, ['is_published', 'show_in_footer', 'show_in_header']);
    }

    public function destroy(Page $page): RedirectResponse
    {
        $this->authorize('delete', $page);

        $page->delete();

        return redirect()->route('admin.pages.index')->with('success', '页面已删除。');
    }
}
