<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CouponType;
use App\Http\Requests\Admin\CouponRequest;
use App\Models\Coupon;
use App\Support\Admin\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CouponController extends AdminController
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Coupon::class);

        $list = ListQuery::for(Coupon::query(), $request)
            ->search(['name', 'code'])
            ->sorts(['created' => 'created_at', 'name' => 'name', 'used' => 'times_used', 'ends' => 'ends_at'], default: 'created', defaultDirection: 'desc');

        return view('admin.coupons.index', [
            'coupons' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Coupon::class);

        return view('admin.coupons.form', ['coupon' => new Coupon(['type' => CouponType::Percent, 'is_active' => true])]);
    }

    public function store(CouponRequest $request): RedirectResponse
    {
        $this->authorize('create', Coupon::class);

        Coupon::query()->create($request->couponData());

        return redirect()->route('admin.coupons.index')->with('success', '优惠活动已创建。');
    }

    public function edit(Coupon $coupon): View
    {
        $this->authorize('update', $coupon);

        return view('admin.coupons.form', ['coupon' => $coupon]);
    }

    public function update(CouponRequest $request, Coupon $coupon): RedirectResponse
    {
        $this->authorize('update', $coupon);

        $coupon->update($request->couponData());

        return redirect()->route('admin.coupons.edit', $coupon)->with('success', '优惠活动已保存。');
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $this->authorize('delete', $coupon);

        $coupon->delete();

        return redirect()->route('admin.coupons.index')->with('success', '优惠活动已删除。');
    }
}
