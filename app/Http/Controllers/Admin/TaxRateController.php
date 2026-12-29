<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\TaxRateRequest;
use App\Models\TaxRate;
use App\Support\Admin\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TaxRateController extends AdminController
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', TaxRate::class);

        $countries = config('countries');
        $list = ListQuery::for(TaxRate::query(), $request)
            ->search(function ($query, string $term) use ($countries): void {
                // 也能按国家名搜索（例如 "United"）
                $codes = array_keys(array_filter($countries, fn (string $name) => stripos($name, $term) !== false));
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)
                    ->orWhere('state', 'like', $like)
                    ->orWhere('country_code', $term)
                    ->orWhereIn('country_code', $codes));
            })
            ->sorts(['country' => 'country_code', 'rate' => 'rate', 'name' => 'name'], default: 'country');

        return view('admin.tax-rates.index', [
            'rates' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'countries' => $countries,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', TaxRate::class);

        return view('admin.tax-rates.form', ['rate' => new TaxRate(['applies_to_shipping' => true])]);
    }

    public function store(TaxRateRequest $request): RedirectResponse
    {
        $this->authorize('create', TaxRate::class);

        TaxRate::query()->create($request->taxRateData());

        return redirect()->route('admin.tax-rates.index')->with('success', '税率已添加。');
    }

    public function edit(TaxRate $taxRate): View
    {
        $this->authorize('update', $taxRate);

        return view('admin.tax-rates.form', ['rate' => $taxRate]);
    }

    public function update(TaxRateRequest $request, TaxRate $taxRate): RedirectResponse
    {
        $this->authorize('update', $taxRate);

        $taxRate->update($request->taxRateData());

        return redirect()->route('admin.tax-rates.index')->with('success', '税率已保存。');
    }

    public function destroy(TaxRate $taxRate): RedirectResponse
    {
        $this->authorize('delete', $taxRate);

        $taxRate->delete();

        return redirect()->route('admin.tax-rates.index')->with('success', '税率已删除。');
    }
}
