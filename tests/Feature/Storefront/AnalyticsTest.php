<?php

namespace Tests\Feature\Storefront;

use App\Filament\Pages\StoreSettingsPage;
use App\Models\Admin;
use App\Models\Cart;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private function enable(): void
    {
        app(StoreSettings::class)->save(['ga4_measurement_id' => 'G-TEST12345']);
    }

    public function test_without_an_id_there_is_no_analytics_or_consent_prompt(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertDontSee('googletagmanager')
            ->assertDontSee('cookie-consent')
            ->assertSee('We use essential cookies only');
    }

    public function test_with_an_id_visitors_are_asked_for_consent_first(): void
    {
        $this->enable();

        $this->get('/')
            ->assertSee('id="cookie-consent"', false)
            ->assertSee('data-consent="granted"', false)
            ->assertSee('data-consent="denied"', false)
            ->assertSee('"G-TEST12345"', false)
            ->assertSee('Cookie settings')
            ->assertDontSee('<script async src="https://www.googletagmanager.com', false);
    }

    public function test_product_views_and_add_to_cart_are_tracked(): void
    {
        $this->enable();
        $product = Product::factory()->create(['name' => 'Rain Jacket', 'sku' => 'RJ-1', 'price' => 4999, 'quantity' => 5]);

        $this->get(route('products.show', $product))
            ->assertSee('"event":"view_item"', false)
            ->assertSee('"item_id":"RJ-1"', false)
            ->assertSee('"value":49.99', false);

        $this->actingAs(User::factory()->create());
        $this->from(route('products.show', $product))->post('/cart/items', ['product_id' => $product->id, 'quantity' => 2]);

        $this->get(route('products.show', $product))->assertSee('"event":"add_to_cart"', false)->assertSee('"quantity":2', false);
    }

    public function test_checkout_and_purchase_are_tracked_once(): void
    {
        Mail::fake();
        $this->enable();
        $user = User::factory()->create();
        Cart::query()->create(['user_id' => $user->id])->items()->create(['product_id' => Product::factory()->create(['quantity' => 5])->id, 'quantity' => 1]);
        $this->usShipping();

        $this->actingAs($user)->get('/checkout')->assertSee('"event":"begin_checkout"', false);

        Cart::query()->where('user_id', $user->id)->delete();
        $order = $this->placeTestOrder($user);
        app(OrderService::class)->markPaid($order, 'fake', 'test-1', $order->total, 'USD');

        $this->get(route('orders.show', $order))
            ->assertSee('"event":"purchase"', false)
            ->assertSee('"transaction_id":"'.$order->number.'"', false);

        $this->get(route('orders.show', $order))->assertDontSee('"event":"purchase"', false);
    }

    public function test_the_measurement_id_is_validated(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        Livewire::test(StoreSettingsPage::class)
            ->fillForm(['ga4_measurement_id' => 'UA-12345-1'])
            ->call('save')
            ->assertHasFormErrors(['ga4_measurement_id']);
    }
}
