<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    public function test_the_palette_lists_pages_the_admin_may_open(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin')
            ->get('/admin')
            ->assertSee('adminPalette')
            ->assertSee('快速跳转 / 搜索')
            ->assertDontSee('商品管理');
    }

    public function test_search_finds_orders_products_and_customers(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $customer = User::factory()->create(['name' => 'Jane Lantern', 'email' => 'jane@lantern.example']);
        $order = $this->placeTestOrder($customer);
        Product::factory()->create(['name' => 'Lantern Lamp', 'sku' => 'LAMP-1']);

        $this->getJson('/admin/search?q=Lantern')
            ->assertOk()
            ->assertJsonFragment(['group' => '商品', 'label' => 'Lantern Lamp'])
            ->assertJsonFragment(['group' => '顾客', 'label' => 'Jane Lantern'])
            ->assertJsonFragment(['group' => '订单', 'label' => '#'.$order->number]);

        $this->getJson('/admin/search?q=%23'.$order->number)
            ->assertJsonFragment(['url' => route('admin.orders.show', $order)]);

        $this->getJson('/admin/search?q=L')->assertExactJson(['results' => []]);
    }

    public function test_each_group_is_limited_to_five(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        Product::factory()->count(8)->sequence(fn ($s) => ['name' => 'Widget '.$s->index])->create();

        $results = $this->getJson('/admin/search?q=Widget')->json('results');

        $this->assertCount(5, $results);
    }

    public function test_results_follow_permissions(): void
    {
        Product::factory()->create(['name' => 'Secret Widget']);
        User::factory()->create(['name' => 'Widget Fan']);
        $order = $this->placeTestOrder();

        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');

        $this->getJson('/admin/search?q=Widget')->assertExactJson(['results' => []]);
        $this->getJson('/admin/search?q='.$order->number)->assertJsonFragment(['group' => '订单']);
    }
}
