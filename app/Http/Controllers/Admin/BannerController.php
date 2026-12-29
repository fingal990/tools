<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\TogglesFields;
use App\Http\Requests\Admin\BannerRequest;
use App\Models\Banner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 首页轮播图：按排序号从小到大轮播，可设置显示时间段。
 */
class BannerController extends AdminController
{
    use TogglesFields;

    public function index(): View
    {
        $this->authorize('viewAny', Banner::class);

        return view('admin.banners.index', [
            'banners' => Banner::query()->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Banner::class);

        return view('admin.banners.form', ['banner' => new Banner(['is_active' => true, 'sort_order' => (int) Banner::query()->max('sort_order') + 1])]);
    }

    public function store(BannerRequest $request): RedirectResponse
    {
        Banner::query()->create($request->bannerData());

        return redirect()->route('admin.banners.index')->with('success', '轮播图已添加。');
    }

    public function edit(Banner $banner): View
    {
        $this->authorize('view', $banner);

        return view('admin.banners.form', ['banner' => $banner]);
    }

    public function update(BannerRequest $request, Banner $banner): RedirectResponse
    {
        $banner->update($request->bannerData());

        return redirect()->route('admin.banners.edit', $banner)->with('success', '轮播图已保存。');
    }

    public function toggle(Request $request, Banner $banner): JsonResponse
    {
        $this->authorize('update', $banner);

        return $this->toggleField($request, $banner, ['is_active']);
    }

    public function destroy(Banner $banner): RedirectResponse
    {
        $this->authorize('delete', $banner);

        $banner->delete();

        return redirect()->route('admin.banners.index')->with('success', '轮播图已删除。');
    }
}
