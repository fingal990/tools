<?php

namespace Tests\Feature\Admin;

use App\Enums\QuoteStatus;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private function quote(array $attributes = []): Quote
    {
        static $n = 0;
        $n++;

        return Quote::query()->create([
            'token' => Str::random(40), 'number' => sprintf('Q-20270301-%04d', $n), 'status' => QuoteStatus::Submitted,
            'summary' => ['product_name' => 'P4.81'], 'items' => [], 'total' => 372000, 'currency' => 'USD', 'submitted_at' => now(),
            ...$attributes,
        ]);
    }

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

    public function test_search_finds_quotes_and_inquiries(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $quote = $this->quote(['name' => 'Ana Lopez', 'email' => 'ana@lopez.example', 'company' => 'Lopez Events']);
        $inquiry = ContactMessage::factory()->create(['name' => 'Ben Wu', 'email' => 'ben@wu.example', 'company' => 'Lopez Events', 'phone' => '+34 600 111 222']);
        $this->quote(['name' => 'Someone Else', 'email' => 'else@example.com', 'company' => 'Other Co']);

        $results = $this->getJson('/admin/search?q=lopez events')->assertOk()
            ->assertJsonFragment(['group' => '报价单', 'label' => $quote->number, 'url' => route('admin.quotes.show', $quote)])
            ->assertJsonFragment(['group' => '询盘', 'label' => 'Ben Wu', 'url' => route('admin.contact-messages.show', $inquiry)])
            ->json('results');
        $this->assertCount(2, $results);
        $this->assertSame(['group', 'label', 'sub', 'url'], array_keys($results[0]));

        $this->getJson('/admin/search?q='.$quote->number)->assertJsonFragment(['group' => '报价单', 'label' => $quote->number]);
        $this->getJson('/admin/search?q=ana@lopez')->assertJsonFragment(['group' => '报价单', 'label' => $quote->number]);
        $this->getJson('/admin/search?q=Ana Lopez')->assertJsonFragment(['group' => '报价单', 'label' => $quote->number]);
        $this->getJson('/admin/search?q=600 111')->assertJsonFragment(['group' => '询盘', 'label' => 'Ben Wu']);
        $this->getJson('/admin/search?q=ben@wu')->assertJsonFragment(['group' => '询盘', 'label' => 'Ben Wu']);
        $this->getJson('/admin/search?q=Ben Wu')->assertJsonFragment(['group' => '询盘', 'label' => 'Ben Wu']);
    }

    public function test_each_group_is_limited_to_five(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        Product::factory()->count(8)->sequence(fn ($s) => ['name' => 'Widget '.$s->index])->create();
        foreach (range(1, 8) as $i) {
            $this->quote(['company' => 'Widget Co '.$i]);
        }
        ContactMessage::factory()->count(8)->create(['company' => 'Widget Co']);

        $results = collect($this->getJson('/admin/search?q=Widget')->json('results'));

        $this->assertCount(15, $results);
        $this->assertEquals(['商品' => 5, '报价单' => 5, '询盘' => 5], $results->countBy('group')->all());
    }

    public function test_results_follow_permissions(): void
    {
        Product::factory()->create(['name' => 'Secret Widget']);
        User::factory()->create(['name' => 'Widget Fan']);
        $quote = $this->quote(['company' => 'Widget Co']);
        ContactMessage::factory()->create(['name' => 'Widget Buyer']);
        $order = $this->placeTestOrder();

        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');

        $this->getJson('/admin/search?q=Widget')->assertExactJson(['results' => []]);
        $this->getJson('/admin/search?q='.$order->number)->assertJsonFragment(['group' => '订单']);

        // 每组按自己的查看权限
        $this->actingAs(Admin::factory()->withPermissions(['quotes.view'])->create(), 'admin');
        $this->assertSame(['报价单'], array_values(array_unique(array_column($this->getJson('/admin/search?q=Widget')->json('results'), 'group'))));
        $this->getJson('/admin/search?q='.$quote->number)->assertJsonFragment(['label' => $quote->number]);

        Cache::flush();
        $this->actingAs(Admin::factory()->withPermissions(['contact_messages.view'])->create(), 'admin');
        $this->assertSame(['询盘'], array_values(array_unique(array_column($this->getJson('/admin/search?q=Widget')->json('results'), 'group'))));
    }
}
