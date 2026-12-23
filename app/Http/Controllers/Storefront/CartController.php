<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(private readonly CartService $cart) {}

    public function index(): View
    {
        return view('storefront.cart', [
            'cart' => $this->cart->current(),
        ]);
    }

    public function store(Request $request): RedirectResponse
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

        $this->cart->add($product, $variant, (int) $validated['quantity']);

        return back()->with('status', "Added “{$product->name}” to your cart.");
    }

    public function update(Request $request, CartItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_LINE_QUANTITY],
        ]);

        $this->cart->update($item, (int) $validated['quantity']);

        return redirect()->route('cart.index')->with('status', 'Cart updated.');
    }

    public function destroy(CartItem $item): RedirectResponse
    {
        $this->cart->remove($item);

        return redirect()->route('cart.index')->with('status', 'Item removed.');
    }
}
