<?php

namespace Tests\Feature\Promotions;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class CouponRulesTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    public function test_discount_amounts(): void
    {
        $this->assertSame([1000, 0], Coupon::factory()->make(['value' => 10])->discountFor(10000, 500));
        $this->assertSame([1500, 0], Coupon::factory()->fixed(1500)->make()->discountFor(10000, 500));
        $this->assertSame([800, 0], Coupon::factory()->fixed(1500)->make()->discountFor(800, 500), 'Never more than the items cost.');
        $this->assertSame([0, 500], Coupon::factory()->freeShipping()->make()->discountFor(10000, 500));
    }

    public function test_coupons_are_rejected_outside_their_rules(): void
    {
        $this->assertSame('This code is not valid.', Coupon::factory()->make(['is_active' => false])->rejectionReason(5000, null));
        $this->assertSame('This code is not valid.', Coupon::factory()->make(['starts_at' => now()->addDay()])->rejectionReason(5000, null));
        $this->assertSame('This code is not valid.', Coupon::factory()->make(['ends_at' => now()->subMinute()])->rejectionReason(5000, null));
        $this->assertSame('This code has been used up.', Coupon::factory()->make(['usage_limit' => 3, 'times_used' => 3])->rejectionReason(5000, null));
        $this->assertSame('Spend at least $80.00 to use this code.', Coupon::factory()->make(['min_subtotal' => 8000])->rejectionReason(7999, null));
        $this->assertNull(Coupon::factory()->make(['min_subtotal' => 8000, 'ends_at' => now()->addDay()])->rejectionReason(8000, null));
    }

    public function test_once_per_customer_is_checked_by_email(): void
    {
        $coupon = Coupon::factory()->create(['once_per_customer' => true]);
        $order = $this->placeTestOrder();
        $order->update(['coupon_id' => $coupon->id]);

        $this->assertSame('You have already used this code.', $coupon->rejectionReason(5000, $order->email));
        $this->assertNull($coupon->rejectionReason(5000, 'someone-else@example.com'));
    }

    public function test_codes_are_stored_in_uppercase(): void
    {
        $this->assertSame('SUMMER10', Coupon::factory()->create(['code' => ' summer10 '])->code);
    }

    public function test_a_running_sale_lowers_product_and_variant_prices(): void
    {
        $product = Product::factory()->create(['price' => 5000, 'sale_percent' => 20, 'sale_ends_at' => now()->addDay()]);
        $variant = ProductVariant::factory()->for($product)->create(['price' => 6000]);

        $this->assertTrue($product->saleIsActive());
        $this->assertSame(4000, $product->currentPrice());
        $this->assertSame(5000, $product->wasPrice());
        $this->assertSame(4800, $variant->effectivePrice());
    }

    public function test_scheduled_and_finished_sales_do_not_apply(): void
    {
        $upcoming = Product::factory()->create(['price' => 5000, 'sale_percent' => 20, 'sale_starts_at' => now()->addDay()]);
        $finished = Product::factory()->create(['price' => 5000, 'sale_percent' => 20, 'sale_ends_at' => now()->subMinute()]);

        $this->assertSame(5000, $upcoming->currentPrice());
        $this->assertSame(5000, $finished->currentPrice());
        $this->assertFalse($finished->isOnSale());
    }

    public function test_sale_prices_show_in_the_store_and_the_cart(): void
    {
        $product = Product::factory()->create(['name' => 'Wool Scarf', 'price' => 5000, 'quantity' => 5, 'sale_percent' => 20, 'sale_ends_at' => now()->addDays(3)]);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('$40.00')
            ->assertSee('$50.00')
            ->assertSee('20% off until');

        $this->actingAs(User::factory()->create())
            ->post('/cart/items', ['product_id' => $product->id, 'quantity' => 2]);

        $this->get('/cart')->assertSee('$80.00');
    }
}
