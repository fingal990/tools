<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ShippingZoneRequest;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Support\Admin\HasManySync;
use App\Support\Admin\ListQuery;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ShippingZoneController extends AdminController
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', ShippingZone::class);

        $list = ListQuery::for(ShippingZone::query()->withCount('methods'), $request)
            ->search(['name'])
            ->sorts(['sort' => 'sort_order', 'name' => 'name'], default: 'sort');

        return view('admin.shipping-zones.index', [
            'zones' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'countries' => config('countries'),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', ShippingZone::class);

        return $this->form(new ShippingZone(['sort_order' => 0, 'countries' => []]));
    }

    public function store(ShippingZoneRequest $request): RedirectResponse
    {
        $this->authorize('create', ShippingZone::class);

        DB::transaction(function () use ($request): void {
            $zone = ShippingZone::query()->create($request->zoneData());
            HasManySync::sync($zone->methods(), $request->methodRows());
        });

        return redirect()->route('admin.shipping-zones.index')->with('success', '运费区域已添加。');
    }

    public function edit(ShippingZone $shippingZone): View
    {
        $this->authorize('update', $shippingZone);

        return $this->form($shippingZone);
    }

    public function update(ShippingZoneRequest $request, ShippingZone $shippingZone): RedirectResponse
    {
        $this->authorize('update', $shippingZone);

        DB::transaction(function () use ($request, $shippingZone): void {
            $shippingZone->update($request->zoneData());
            HasManySync::sync($shippingZone->methods(), $request->methodRows());
        });

        return redirect()->route('admin.shipping-zones.edit', $shippingZone)->with('success', '运费区域已保存。');
    }

    public function destroy(ShippingZone $shippingZone): RedirectResponse
    {
        $this->authorize('delete', $shippingZone);

        $shippingZone->delete();

        return redirect()->route('admin.shipping-zones.index')->with('success', '运费区域已删除。');
    }

    private function form(ShippingZone $zone): View
    {
        $rows = $zone->exists
            ? $zone->methods->map(fn (ShippingMethod $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'description' => $m->description,
                'is_active' => $m->is_active,
                'base_price' => Money::fromCents($m->base_price),
                'price_per_kg' => Money::fromCents($m->price_per_kg),
                'free_over' => Money::fromCents($m->free_over),
            ])->all()
            : [self::blankMethod()];

        // 校验失败返回时，用提交的内容
        $rows = array_map(
            fn (array $row) => [...$row, 'is_active' => filter_var($row['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN)],
            array_values(old('methods', $rows)),
        );

        return view('admin.shipping-zones.form', [
            'zone' => $zone,
            'methodRows' => $rows,
            'blankMethod' => self::blankMethod(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function blankMethod(): array
    {
        return ['id' => null, 'name' => '', 'description' => '', 'is_active' => true, 'base_price' => 0, 'price_per_kg' => 0, 'free_over' => null];
    }
}
