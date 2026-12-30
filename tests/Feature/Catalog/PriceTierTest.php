<?php

namespace Tests\Feature\Catalog;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Services\Catalog\CatalogCsv;
use App\Services\Checkout\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class PriceTierTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private function cabinet(array $attributes = []): Product
    {
        $product = Product::factory()->madeToOrder()->create(['price' => 15500, 'weight' => 8000, ...$attributes]);
        $product->priceTiers()->createMany([
            ['min_quantity' => 10, 'price' => 14900],
            ['min_quantity' => 50, 'price' => 13900],
        ]);

        return $product->load('priceTiers');
    }

    public function test_tier_boundaries(): void
    {
        $product = $this->cabinet();

        $this->assertSame(15500, $product->unitPriceFor(1));
        $this->assertSame(15500, $product->unitPriceFor(9));
        $this->assertSame(14900, $product->unitPriceFor(10));
        $this->assertSame(14900, $product->unitPriceFor(49));
        $this->assertSame(13900, $product->unitPriceFor(50));
        $this->assertSame(13900, $product->unitPriceFor(5000));

        $this->assertSame([
            ['from' => 1, 'to' => 9, 'price' => 15500],
            ['from' => 10, 'to' => 49, 'price' => 14900],
            ['from' => 50, 'to' => null, 'price' => 13900],
        ], $product->tierTable());
    }

    public function test_sale_applies_on_top_of_the_tier_and_variant_prices_win(): void
    {
        $product = $this->cabinet(['sale_percent' => 10]);

        $this->assertSame(13410, $product->unitPriceFor(10));

        $own = ProductVariant::factory()->for($product)->create(['price' => 20000]);
        $same = ProductVariant::factory()->for($product)->create(['price' => null]);

        $this->assertSame(18000, $product->unitPriceFor(50, $own));
        $this->assertSame(12510, $product->unitPriceFor(50, $same));
    }

    public function test_cart_and_order_use_the_volume_price(): void
    {
        $product = $this->cabinet();

        $this->post(route('cart.items.store'), ['product_id' => $product->id, 'quantity' => 9])->assertSessionHasNoErrors();
        $item = CartItem::query()->sole();
        $this->assertSame(15500, $item->unitPrice());

        $cart = Cart::query()->sole();
        $this->withCookie(CartService::COOKIE, (string) $cart->id)
            ->patch(route('cart.items.update', $item), ['quantity' => 10])
            ->assertRedirect(route('cart.index'));

        $this->withCookie(CartService::COOKIE, (string) $cart->id)
            ->get(route('cart.index'))
            ->assertSee('$149.00')
            ->assertSee('$1,490.00');

        $order = $this->placeTestOrder(product: $product, quantity: 24);
        $line = $order->items->sole();
        $this->assertSame(14900, $line->unit_price);
        $this->assertSame(24 * 14900, $line->line_total);
        $this->assertSame(24 * 14900, $order->subtotal);
    }

    public function test_placing_an_order_fails_when_tiers_changed_after_review(): void
    {
        $product = $this->cabinet();
        $method = $this->usShipping();
        $cart = Cart::query()->create();
        $cart->items()->create(['product_id' => $product->id, 'quantity' => 10]);

        $checkout = app(CheckoutService::class);
        $expected = $checkout->quote($cart->items()->with('product.priceTiers')->get(), $this->usAddress(), $method->id)->total();

        $product->priceTiers()->where('min_quantity', 10)->update(['price' => 14500]);

        $this->expectException(ValidationException::class);
        $checkout->placeOrder($cart, 'a@example.com', $this->usAddress(), $method->id, 'fake', $expected);
    }

    public function test_product_page_shows_the_volume_pricing_table(): void
    {
        $product = $this->cabinet();

        $this->get(route('products.show', $product))
            ->assertSee('Volume pricing')
            ->assertSeeInOrder(['1 – 9 pcs', '$155.00', '10 – 49 pcs', '$149.00', '50+ pcs', '$139.00']);
    }

    public function test_admin_saves_tiers_and_validates_them(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');

        $this->post('/admin/products', [
            'name' => 'Cabinet', 'sku' => 'CAB-1', 'price' => '155',
            'tiers' => [['min_quantity' => '50', 'price' => '139'], ['min_quantity' => '10', 'price' => '149.5']],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->sole();
        $this->assertSame([[10, 14950], [50, 13900]], $product->priceTiers->map(fn ($t) => [$t->min_quantity, $t->price])->all());

        $this->get("/admin/products/{$product->id}/edit")->assertSee('149.50');

        $this->put("/admin/products/{$product->id}", [
            'name' => 'Cabinet', 'sku' => 'CAB-1', 'price' => '155',
            'tiers' => [['min_quantity' => '10', 'price' => '1'], ['min_quantity' => '10', 'price' => '2'], ['min_quantity' => '0', 'price' => '']],
        ])->assertSessionHasErrors(['tiers.0.min_quantity', 'tiers.2.min_quantity', 'tiers.2.price']);

        $this->put("/admin/products/{$product->id}", ['name' => 'Cabinet', 'sku' => 'CAB-1', 'price' => '155'])->assertSessionHasNoErrors();
        $this->assertSame(0, $product->priceTiers()->count());
    }

    public function test_csv_tiers_round_trip(): void
    {
        $this->assertSame([['min_quantity' => 1, 'price' => 15500], ['min_quantity' => 10, 'price' => 14900]], CatalogCsv::parseTiers('10:149; 1:155;'));
        $this->assertSame('1:155;10:149.5', CatalogCsv::formatTiers([['min_quantity' => 10, 'price' => 14950], ['min_quantity' => 1, 'price' => 15500]]));

        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "sku,name,price,price_tiers,stock_status\nCAB-1,Cabinet,155,1:155;10:149,made_to_order\nBAD-1,Bad,1,ten:5,\n");

        $result = app(CatalogCsv::class)->importProducts($path);

        $this->assertCount(1, $result->errors);
        $this->assertStringContainsString('Row 3', $result->errors[0]);
        $product = Product::query()->where('sku', 'CAB-1')->sole();
        $this->assertFalse($product->tracksStock());
        $this->assertSame([1, 10], $product->priceTiers->pluck('min_quantity')->all());
    }
}
