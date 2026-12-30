<?php

namespace Tests\Feature\Pages;

use App\Models\Cart;
use App\Models\Page;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class PolicyLinksTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Page::factory()->create(['slug' => Page::SHIPPING, 'title' => 'Shipping Policy', 'title_zh' => '配送说明']);
        Page::factory()->create(['slug' => Page::RETURNS, 'title' => 'Returns & Refunds']);
        Page::factory()->draft()->create(['slug' => Page::PAYMENT, 'title' => 'Payment Methods']);
    }

    public function test_policy_links_only_include_published_pages(): void
    {
        $links = Page::policyLinks();

        $this->assertSame([Page::SHIPPING, Page::RETURNS], array_keys($links));
        $this->assertSame(route('pages.show', Page::SHIPPING), $links[Page::SHIPPING]['url']);
        $this->assertNull(Page::urlFor(Page::PAYMENT));
        $this->assertNotNull(Page::urlFor(Page::RETURNS));
    }

    public function test_the_product_page_links_to_policies(): void
    {
        $product = Product::factory()->create();

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee(route('pages.show', Page::SHIPPING), false)
            ->assertSee('Returns &amp; Refunds', false)
            ->assertDontSee(route('pages.show', Page::PAYMENT), false);

        $this->enableChineseStorefront()->withSession(['locale' => 'zh_CN'])->get(route('products.show', $product))->assertSee('配送说明');
    }

    public function test_the_checkout_links_to_policies(): void
    {
        Page::factory()->create(['slug' => Page::TERMS, 'title' => 'Terms of Service']);
        $this->usShipping();
        $user = User::factory()->create();
        Cart::query()->create(['user_id' => $user->id])->items()->create(['product_id' => Product::factory()->create(['quantity' => 5])->id, 'quantity' => 1]);

        $this->actingAs($user)
            ->withSession(['checkout' => ['email' => $user->email, 'address' => $this->usAddress(), 'address_id' => null]])
            ->get('/checkout/review')
            ->assertOk()
            ->assertSee(route('pages.show', Page::TERMS), false)
            ->assertDontSee(route('pages.show', Page::PRIVACY), false)
            ->assertSee(route('pages.show', Page::SHIPPING), false)
            ->assertSee(route('pages.show', Page::RETURNS), false);
    }

    public function test_pages_are_queried_once_per_request(): void
    {
        $product = Product::factory()->create();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('products.show', $product))->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => preg_match('/from [`"]?pages[`"]?/i', $sql));
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(1, $queries->count(), $queries->implode("\n"));
    }
}
