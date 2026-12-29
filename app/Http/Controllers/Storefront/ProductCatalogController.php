<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\FiltersProducts;
use App\Http\Controllers\Storefront\Concerns\SortsProducts;
use App\Models\Category;
use App\Models\Product;
use App\Support\SiteLayout;
use App\Support\StoreSettings;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Product center (/products): every product on sale, with the LED filters and sorting of the
 * category pages. The header and SEO texts are set in 店铺设置 → 产品中心首屏.
 */
class ProductCatalogController extends Controller
{
    use FiltersProducts, SortsProducts;

    public function __invoke(Request $request, SiteLayout $layout, StoreSettings $store): View
    {
        $query = Product::query()->active()->with(['variants', 'spec']);

        $filterOptions = $this->filterOptions($query);
        $filters = $this->applySpecFilters($query, $request);
        $sort = $this->applySort($query, $request);

        $hero = $layout->productsHero();

        return view('storefront.products.index', [
            'hero' => $hero,
            'seo' => [
                'title' => $store->get('products_meta_title') ?: $hero['title'],
                'full_title' => filled($store->get('products_meta_title')),
                'keywords' => $store->get('products_meta_keywords'),
                'description' => $store->get('products_meta_description') ?: $hero['subtitle'],
            ],
            'categories' => Category::query()->active()->whereNull('parent_id')->orderBy('sort_order')->orderBy('name')->get(),
            'products' => $query->paginate(config('shop.products_per_page'))->withQueryString(),
            'sort' => $sort,
            'sortOptions' => $this->sortOptions,
            'filters' => $filters,
            'filterOptions' => $filterOptions,
        ]);
    }
}
