<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WishlistController extends Controller
{
    public function index(Request $request): View
    {
        return view('account.wishlist', [
            'products' => $request->user()->wishlist()->with('variants')->get(),
        ]);
    }

    public function toggle(Request $request, Product $product): RedirectResponse
    {
        $changes = $request->user()->wishlist()->toggle($product->id);

        return back()->with('status', $changes['attached'] !== []
            ? "Saved “{$product->name}” to your wishlist."
            : "Removed “{$product->name}” from your wishlist.");
    }

    /**
     * Guests sign in first and come back to the product.
     */
    public function signIn(Product $product): RedirectResponse
    {
        session()->put('url.intended', route('products.show', $product));

        return redirect()->route('login');
    }
}
