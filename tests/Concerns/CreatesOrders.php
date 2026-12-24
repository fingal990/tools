<?php

namespace Tests\Concerns;

use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\User;
use App\Services\Checkout\CheckoutService;

trait CreatesOrders
{
    /**
     * A $5.00 flat-rate method for the United States.
     */
    protected function usShipping(array $attributes = []): ShippingMethod
    {
        $zone = ShippingZone::query()->firstOrCreate(['name' => 'United States'], ['countries' => ['US']]);

        return ShippingMethod::factory()->for($zone, 'zone')->create(['base_price' => 500, ...$attributes]);
    }

    /**
     * @return array<string, string>
     */
    protected function usAddress(array $overrides = []): array
    {
        return [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'line1' => '1 Market St',
            'city' => 'San Francisco',
            'state' => 'CA',
            'postal_code' => '94105',
            'country_code' => 'US',
            'phone' => '+1 415 555 0100',
            ...$overrides,
        ];
    }

    /**
     * Places a pending order through the real checkout service.
     */
    protected function placeTestOrder(?User $user = null, ?Product $product = null, int $quantity = 2, string $gateway = 'fake', ?ProductVariant $variant = null): Order
    {
        $product ??= $variant?->product ?? Product::factory()->create(['price' => 2000, 'quantity' => 10, 'weight' => 500]);
        $method = ShippingMethod::query()->first() ?? $this->usShipping();

        $cart = Cart::query()->create(['user_id' => $user?->id]);
        $cart->items()->create(['product_id' => $product->id, 'product_variant_id' => $variant?->id, 'quantity' => $quantity]);

        $checkout = app(CheckoutService::class);
        $address = $this->usAddress();
        $quote = $checkout->quote($cart->items()->with(['product', 'variant'])->get(), $address, $method->id);

        return $checkout->placeOrder(
            cart: $cart,
            email: $user->email ?? 'guest@example.com',
            address: $address,
            shippingMethodId: $method->id,
            paymentMethod: $gateway,
            expectedTotal: $quote->total(),
            user: $user,
        );
    }
}
