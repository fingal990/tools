<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\SortsProducts;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CategoryController extends Controller
{
    use SortsProducts;

    public function show(Request $request, Category $category): View
    {
        abort_unless($category->is_active, 404);

        // A category page also lists products from its sub-categories.
        $categoryIds = $category->descendantIds();

        $query = Product::query()
            ->active()
            ->with('variants')
            ->whereHas('categories', fn (Builder $q) => $q->whereIn('categories.id', $categoryIds));

        $sort = $this->applySort($query, $request);

        return view('storefront.category', [
            'category' => $category,
            'breadcrumbs' => $category->ancestors(),
            'subcategories' => $category->children()->active()->get(),
            'products' => $query->paginate(config('shop.products_per_page'))->withQueryString(),
            'sort' => $sort,
            'sortOptions' => $this->sortOptions,
        ]);
    }
}
