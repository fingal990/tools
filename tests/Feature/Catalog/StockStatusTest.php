<?php

namespace Tests\Feature\Catalog;

use App\Enums\OrderStatus;
use App\Enums\RolePreset;
use App\Enums\StockStatus;
use App\Models\Admin;
use App\Models\CartItem;
use App\Models\Product;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class StockStatusTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    public function test_made_to_order_products_can_be_bought_without_stock(): void
    {
        $product = Product::factory()->madeToOrder()->create(['price' => 15500, 'lead_time' => 'Ships within 15 days']);

        $this->assertTrue($product->inStock());
        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Made to order')
            ->assertSee('Ships within 15 days')
            ->assertSee('schema.org\/MadeToOrder', false)
            ->assertDontSee('Out of stock');

        $this->post(route('cart.items.store'), ['product_id' => $product->id, 'quantity' => 24])->assertSessionHasNoErrors();
        $this->assertSame(24, CartItem::query()->sole()->quantity);

        $order = $this->placeTestOrder(product: $product, quantity: 24);

        $this->assertSame(0, $product->fresh()->quantity, 'No stock is taken.');
        $this->assertFalse($order->items->sole()->stock_reserved);

        app(OrderService::class)->cancel($order->fresh(), null);
        $this->assertSame(OrderStatus::Canceled, $order->fresh()->status);
        $this->assertSame(0, $product->fresh()->quantity, 'Cancelling does not add stock back.');
    }

    public function test_in_stock_products_keep_the_stock_rules(): void
    {
        $product = Product::factory()->create(['quantity' => 3]);

        $this->post(route('cart.items.store'), ['product_id' => $product->id, 'quantity' => 4])->assertSessionHasErrors('quantity');

        $order = $this->placeTestOrder(product: $product, quantity: 2);
        $this->assertSame(1, $product->fresh()->quantity);
        $this->assertTrue($order->items->sole()->stock_reserved);

        app(OrderService::class)->cancel($order->fresh(), null);
        $this->assertSame(3, $product->fresh()->quantity);
    }

    public function test_line_quantity_limit_comes_from_config(): void
    {
        $product = Product::factory()->madeToOrder()->create();

        $this->post(route('cart.items.store'), ['product_id' => $product->id, 'quantity' => 500])->assertSessionHasNoErrors();

        config(['shop.max_line_quantity' => 100]);
        $this->post(route('cart.items.store'), ['product_id' => $product->id, 'quantity' => 101])->assertSessionHasErrors('quantity');
    }

    public function test_admin_sets_the_stock_status(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');

        $this->post('/admin/products', ['name' => 'Cabinet', 'sku' => 'CAB-1', 'price' => '155', 'stock_status' => 'made_to_order', 'lead_time' => '15 days'])
            ->assertSessionHasNoErrors();

        $product = Product::query()->sole();
        $this->assertSame(StockStatus::MadeToOrder, $product->stock_status);
        $this->assertSame('15 days', $product->lead_time);
        $this->get('/admin/products')->assertSee('按订单生产');
        $this->get('/admin/products?tab=low_stock')->assertDontSee('Cabinet');

        $this->post('/admin/products', ['name' => 'Bad', 'price' => '1', 'stock_status' => 'maybe'])->assertSessionHasErrors('stock_status');
    }
}
