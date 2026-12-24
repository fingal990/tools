<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Support\Analytics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    // CartService is injected per action, not in the constructor: Laravel reuses
    // controller instances, and the service memoizes the cart it loaded.

    public function index(CartService $cart): View
    {
        return view('storefront.cart', [
            'cart' => $cart->current(),
        ]);
    }

    public function store(Request $request, CartService $cart): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_LINE_QUANTITY],
        ]);

        $product = Product::query()->findOrFail($validated['product_id']);
        $variant = isset($validated['variant_id'])
            ? ProductVariant::query()->find($validated['variant_id'])
            : null;

        $item = $cart->add($product, $variant, (int) $validated['quantity']);
        app(Analytics::class)->addToCart($item->load(['product.brand', 'variant']), (int) $validated['quantity']);

        return back()->with('status', "Added “{$product->name}” to your cart.");
    }

    public function update(Request $request, CartItem $item, CartService $cart): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_LINE_QUANTITY],
        ]);

        $cart->update($item, (int) $validated['quantity']);

        return redirect()->route('cart.index')->with('status', 'Cart updated.');
    }

    public function destroy(CartItem $item, CartService $cart): RedirectResponse
    {
        $cart->remove($item);

        return redirect()->route('cart.index')->with('status', 'Item removed.');
    }
}
