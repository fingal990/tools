<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\StartsPayments;
use App\Http\Requests\CheckoutAddressRequest;
use App\Models\Cart;
use App\Models\User;
use App\Payments\PaymentGatewayManager;
use App\Services\CartService;
use App\Services\Checkout\CheckoutService;
use App\Services\Checkout\ShippingCalculator;
use App\Support\Analytics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Two steps: (1) email and shipping address, (2) shipping method,
 * payment method and review. The address is kept in the session.
 */
class CheckoutController extends Controller
{
    use StartsPayments;

    private const SESSION_KEY = 'checkout';

    public function address(Request $request, CartService $carts, ShippingCalculator $shipping): RedirectResponse|View
    {
        $cart = $this->readyCart($carts);

        if ($cart instanceof RedirectResponse) {
            return $cart;
        }

        app(Analytics::class)->beginCheckout($cart->items, $cart->subtotal());

        $user = $this->customer($request);
        $saved = $request->session()->get(self::SESSION_KEY, []);
        $countries = $shipping->shippableCountries();

        return view('checkout.address', [
            'cart' => $cart,
            'user' => $user,
            'savedAddresses' => $user?->addresses ?? collect(),
            'countries' => $countries,
            'email' => $saved['email'] ?? '',
            'address' => $saved['address'] ?? ['country_code' => array_key_exists('US', $countries) ? 'US' : array_key_first($countries)],
            'selectedAddressId' => $saved['address_id'] ?? $user?->addresses->firstWhere('is_default', true)?->id,
        ]);
    }

    public function storeAddress(CheckoutAddressRequest $request, CartService $carts, ShippingCalculator $shipping): RedirectResponse
    {
        $cart = $this->readyCart($carts);

        if ($cart instanceof RedirectResponse) {
            return $cart;
        }

        $user = $this->customer($request);
        $addressId = null;

        if ($request->usesSavedAddress()) {
            $saved = $user->addresses()->findOrFail($request->integer('address_id'));

            if (! array_key_exists($saved->country_code, $shipping->shippableCountries())) {
                return back()->withErrors(['address_id' => "Sorry, we do not ship to {$saved->countryName()} yet."]);
            }

            $address = $saved->only(CheckoutService::ADDRESS_FIELDS);
            $addressId = $saved->id;
        } else {
            $address = $request->safe()->only(CheckoutService::ADDRESS_FIELDS);

            if ($user && $request->boolean('save_address')) {
                $created = $user->addresses()->create([...$address, 'is_default' => $user->addresses()->doesntExist()]);
                $addressId = $created->id;
            }
        }

        $request->session()->put(self::SESSION_KEY, [
            'email' => $user?->email ?? $request->validated('email'),
            'address' => $address,
            'address_id' => $addressId,
            // Keep a code that was already applied when the address changes.
            'coupon' => $request->session()->get(self::SESSION_KEY.'.coupon'),
        ]);

        return redirect()->route('checkout.review');
    }

    public function review(Request $request, CartService $carts, CheckoutService $checkout, PaymentGatewayManager $gateways): RedirectResponse|View
    {
        $cart = $this->readyCart($carts);

        if ($cart instanceof RedirectResponse) {
            return $cart;
        }

        $details = $request->session()->get(self::SESSION_KEY);

        if (! isset($details['address'])) {
            return redirect()->route('checkout');
        }

        $requestedMethod = $request->integer('shipping') ?: (int) old('shipping_method_id') ?: null;

        return view('checkout.review', [
            'cart' => $cart,
            'email' => $details['email'],
            'address' => $details['address'],
            'quote' => $checkout->quote($cart->items, $details['address'], $requestedMethod, $details['coupon'] ?? null, $details['email']),
            'couponCode' => $details['coupon'] ?? null,
            'gateways' => $gateways->available(),
        ]);
    }

    public function applyCoupon(Request $request, CartService $carts, CheckoutService $checkout): RedirectResponse
    {
        $cart = $this->readyCart($carts);

        if ($cart instanceof RedirectResponse) {
            return $cart;
        }

        $details = $request->session()->get(self::SESSION_KEY);

        if (! isset($details['address'])) {
            return redirect()->route('checkout');
        }

        $code = trim($request->validate(['coupon' => ['required', 'string', 'max:50']])['coupon']);
        $quote = $checkout->quote($cart->items, $details['address'], null, $code, $details['email']);

        if ($quote->couponError !== null) {
            return back()->withErrors(['coupon' => $quote->couponError])->withInput();
        }

        $request->session()->put(self::SESSION_KEY.'.coupon', $code);

        return back()->with('status', "Code applied: {$quote->coupon->summary()}.");
    }

    public function removeCoupon(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY.'.coupon');

        return back()->with('status', 'Code removed.');
    }

    public function place(Request $request, CartService $carts, CheckoutService $checkout, PaymentGatewayManager $gateways): RedirectResponse
    {
        $cart = $this->readyCart($carts);

        if ($cart instanceof RedirectResponse) {
            return $cart;
        }

        $details = $request->session()->get(self::SESSION_KEY);

        if (! isset($details['address'])) {
            return redirect()->route('checkout');
        }

        $validated = $request->validate([
            'shipping_method_id' => ['required', 'integer'],
            'payment_method' => ['required', Rule::in(array_keys($gateways->available()))],
            'expected_total' => ['required', 'integer'],
            'customer_note' => ['nullable', 'string', 'max:1000'],
        ], [
            'payment_method.required' => 'Please choose a payment method.',
        ]);

        $order = $checkout->placeOrder(
            cart: $cart,
            email: $details['email'],
            address: $details['address'],
            shippingMethodId: (int) $validated['shipping_method_id'],
            paymentMethod: $validated['payment_method'],
            expectedTotal: (int) $validated['expected_total'],
            user: $this->customer($request),
            note: $validated['customer_note'] ?? null,
            couponCode: $details['coupon'] ?? null,
        );

        $request->session()->forget(self::SESSION_KEY);

        return $this->redirectToGateway($order, $gateways->get($validated['payment_method']));
    }

    /**
     * Sends guests to sign in and come back to the checkout afterwards.
     */
    public function signIn(Request $request): RedirectResponse
    {
        $request->session()->put('url.intended', route('checkout'));

        return redirect()->route('login');
    }

    private function readyCart(CartService $carts): Cart|RedirectResponse
    {
        $cart = $carts->current();

        if (! $cart || $cart->items->isEmpty()) {
            return redirect()->route('cart.index')->withErrors(['cart' => 'Your cart is empty.']);
        }

        if ($cart->items->contains(fn ($item) => $item->problem() !== null)) {
            return redirect()->route('cart.index')->withErrors(['cart' => 'Please fix the items marked below before checking out.']);
        }

        return $cart;
    }

    private function customer(Request $request): ?User
    {
        $user = $request->user('web');

        return $user instanceof User ? $user : null;
    }
}
