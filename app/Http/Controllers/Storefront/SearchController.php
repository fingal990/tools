<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\FiltersProducts;
use App\Http\Controllers\Storefront\Concerns\SortsProducts;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    use FiltersProducts, SortsProducts;

    public function __invoke(Request $request): View
    {
        $term = trim($request->string('q')->limit(100, '')->toString());

        $products = null;
        $sort = 'newest';
        $filters = ['pitch' => [], 'encapsulation' => [], 'environment' => [], 'attr' => []];
        $filterOptions = $filters;

        if ($term !== '') {
            $query = Product::query()->active()->with(['variants', 'spec'])->search($term);
            $filterOptions = $this->filterOptions($query);
            $filters = $this->applySpecFilters($query, $request);
            $sort = $this->applySort($query, $request);
            $products = $query->paginate(config('shop.products_per_page'))->withQueryString();
            // 工作台 → 访问统计：搜索词和结果数（RecordVisit 写入）
            $request->attributes->set('stats.results', $products->total());
        }

        return view('storefront.search', [
            'term' => $term,
            'products' => $products,
            'sort' => $sort,
            'sortOptions' => $this->sortOptions,
            'filters' => $filters,
            'filterOptions' => $filterOptions,
        ]);
    }
}
