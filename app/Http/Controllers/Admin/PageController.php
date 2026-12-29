<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\TogglesFields;
use App\Http\Requests\Admin\PageRequest;
use App\Models\Page;
use App\Support\Admin\ListQuery;
use App\Support\PagePresets;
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

        $slugs = Page::query()->whereIn('slug', [PagePresets::LEGACY_SHIPPING_RETURNS, Page::SHIPPING, Page::RETURNS])->pluck('slug')->all();

        return view('admin.pages.index', [
            'pages' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'missingPresets' => PagePresets::missing(),
            // 旧的「配送与退货」还在，而且已经有拆开的两个新页面
            'legacyShippingReturns' => in_array(PagePresets::LEGACY_SHIPPING_RETURNS, $slugs, true)
                && in_array(Page::SHIPPING, $slugs, true) && in_array(Page::RETURNS, $slugs, true)
                ? Page::query()->where('slug', PagePresets::LEGACY_SHIPPING_RETURNS)->first()
                : null,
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

    /**
     * 一键生成缺少的常用页面（存为草稿，检查方括号里的内容后再发布）。
     */
    public function createPresets(): RedirectResponse
    {
        $this->authorize('create', Page::class);

        $count = PagePresets::create(published: false);

        return redirect()->route('admin.pages.index')->with('success', $count > 0
            ? "已生成 {$count} 个页面（草稿）。请把方括号里的内容改成你店铺的实际信息，再打开「发布」。"
            : '常用页面都已经存在，没有新生成。');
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
