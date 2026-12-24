<?php

namespace Tests\Feature\Promotions;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class CouponCheckoutTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private User $user;

    private ShippingMethod $shipping;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.fake' => true]);
        Mail::fake();

        // Cart: 2 × $50.00 = $100.00, shipping $5.00.
        $this->shipping = $this->usShipping();
        $this->user = User::factory()->create();
        $product = Product::factory()->create(['price' => 5000, 'quantity' => 10]);
        Cart::query()->create(['user_id' => $this->user->id])->items()->create(['product_id' => $product->id, 'quantity' => 2]);

        $this->actingAs($this->user)->withSession([
            'checkout' => ['email' => $this->user->email, 'address' => $this->usAddress(), 'address_id' => null],
        ]);
    }

    private function place(int $expectedTotal): TestResponse
    {
        return $this->post('/checkout/place', [
            'shipping_method_id' => $this->shipping->id,
            'payment_method' => 'fake',
            'expected_total' => $expectedTotal,
        ]);
    }

    public function test_a_code_lowers_the_total_and_is_counted_once_used(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'SAVE10', 'value' => 10]);

        $this->post('/checkout/coupon', ['coupon' => 'save10'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Code applied: 10% off.');

        $this->get('/checkout/review')
            ->assertOk()
            ->assertSee('Discount (SAVE10)')
            ->assertSee('−$10.00', false)
            ->assertSee('$95.00');

        $this->place(9500)->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame(1000, $order->discount_total);
        $this->assertSame('SAVE10', $order->coupon_code);
        $this->assertSame(9500, $order->total);
        $this->assertSame(1, $coupon->fresh()->times_used);
    }

    public function test_invalid_codes_show_an_error(): void
    {
        Coupon::factory()->create(['code' => 'BIG', 'min_subtotal' => 20000]);

        $this->post('/checkout/coupon', ['coupon' => 'NOPE'])->assertSessionHasErrors(['coupon' => 'This code is not valid.']);
        $this->post('/checkout/coupon', ['coupon' => 'BIG'])->assertSessionHasErrors(['coupon' => 'Spend at least $200.00 to use this code.']);
        $this->assertNull(session('checkout.coupon'));
    }

    public function test_tax_is_charged_after_the_discount(): void
    {
        TaxRate::factory()->create(['country_code' => 'US', 'state' => 'CA', 'rate' => '10.000', 'applies_to_shipping' => true]);
        Coupon::factory()->fixed(2000)->create(['code' => 'TWENTY']);

        $this->post('/checkout/coupon', ['coupon' => 'TWENTY']);

        // ($100 - $20 + $5) × 10 % = $8.50 → total $93.50
        $this->place(9350)->assertSessionHasNoErrors();
        $this->assertSame(850, Order::query()->sole()->tax_total);
    }

    public function test_free_shipping_codes_remove_the_shipping_cost(): void
    {
        Coupon::factory()->freeShipping()->create(['code' => 'SHIPFREE']);

        $this->post('/checkout/coupon', ['coupon' => 'SHIPFREE']);
        $this->place(10000)->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame(500, $order->shipping_total);
        $this->assertSame(500, $order->discount_total);
        $this->assertSame(10000, $order->total);
    }

    public function test_automatic_promotions_apply_without_a_code(): void
    {
        Coupon::factory()->automatic()->fixed(1000)->create(['name' => '$10 off orders over $80', 'min_subtotal' => 8000]);
        Coupon::factory()->automatic()->fixed(500)->create(['name' => 'Smaller deal']);

        $this->get('/checkout/review')
            ->assertSee('Promotion applied automatically: $10 off orders over $80.')
            ->assertSee('$95.00');

        $this->place(9500)->assertSessionHasNoErrors();
        $this->assertSame('$10 off orders over $80', Order::query()->sole()->coupon_code);
    }

    public function test_a_code_that_ran_out_cannot_be_used(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'LAST', 'usage_limit' => 1]);
        $this->post('/checkout/coupon', ['coupon' => 'LAST']);

        // Someone else used the last one after it was applied.
        $coupon->update(['times_used' => 1]);

        $this->place(9500)->assertSessionHasErrors(['coupon' => 'This code has been used up.']);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_canceling_an_order_gives_the_use_back(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'ONCE', 'usage_limit' => 1]);
        $this->post('/checkout/coupon', ['coupon' => 'ONCE']);
        $this->place(9500);

        app(OrderService::class)->cancel(Order::query()->sole());

        $this->assertSame(0, $coupon->fresh()->times_used);
    }

    public function test_codes_can_be_removed(): void
    {
        Coupon::factory()->create(['code' => 'SAVE10']);
        $this->post('/checkout/coupon', ['coupon' => 'SAVE10']);

        $this->delete('/checkout/coupon')->assertSessionHas('status', 'Code removed.');
        $this->assertNull(session('checkout.coupon'));
        $this->get('/checkout/review')->assertSee('$105.00');
    }
}
