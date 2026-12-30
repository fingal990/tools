<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\CompareList;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CompareController extends Controller
{
    public function index(CompareList $compare): View
    {
        $products = $compare->products();

        // Parameter rows in the order they first appear; a product without the value shows a dash.
        $rows = [];

        foreach ($products as $product) {
            foreach ($product->specRows('compare') as $row) {
                $rows[$row['label']][$product->id] = $row['value'];
            }
        }

        return view('storefront.compare', [
            'products' => $products,
            'rows' => $rows,
        ]);
    }

    public function toggle(Product $product, CompareList $compare): RedirectResponse
    {
        abort_unless($product->is_active, 404);

        $result = $compare->toggle($product);

        $message = match ($result) {
            true => "Added “{$product->name}” to compare.",
            false => "Removed “{$product->name}” from compare.",
            null => 'You can compare up to '.CompareList::LIMIT.' products. Remove one first.',
        };

        // Own flash key: the layout shows it on every page, including product lists.
        return back()->with('compare_status', $message);
    }

    public function clear(CompareList $compare): RedirectResponse
    {
        $compare->clear();

        return redirect()->route('compare.index');
    }
}
