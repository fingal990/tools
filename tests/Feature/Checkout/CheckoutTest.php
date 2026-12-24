<?php

namespace Tests\Feature\Checkout;

use App\Enums\OrderStatus;
use App\Mail\NewOrderAlert;
use App\Mail\OrderConfirmation;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\TaxRate;
use App\Models\User;
use App\Payments\FakeGateway;
use App\Payments\PaymentGatewayManager;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private Product $product;

    private ShippingMethod $standard;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.fake' => true]);
        Mail::fake();

        $this->standard = $this->usShipping(['name' => 'Standard']);
        $this->product = Product::factory()->create(['name' => 'Canvas Tote', 'price' => 2000, 'quantity' => 5, 'weight' => 500]);
    }

    private function fillCart(?User $user = null, int $quantity = 2): Cart
    {
        $cart = Cart::query()->create(['user_id' => $user?->id]);
        $cart->items()->create(['product_id' => $this->product->id, 'quantity' => $quantity]);

        return $cart;
    }

    /**
     * Puts a shipping address in the checkout session, as step 1 does.
     */
    private function withCheckoutAddress(string $email = 'jane@example.com', array $address = []): static
    {
        return $this->withSession(['checkout' => ['email' => $email, 'address' => $this->usAddress($address), 'address_id' => null]]);
    }

    public function test_a_guest_can_check_out_and_pay(): void
    {
        config(['shop.order_notification_email' => 'owner@example.com']);
        $cart = $this->fillCart();
        $this->withCookie(CartService::COOKIE, (string) $cart->id);

        $this->get('/checkout')->assertOk()->assertSee('Shipping address');

        $this->post('/checkout', ['email' => 'jane@example.com', ...$this->usAddress()])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('checkout.review'));

        $this->assertSame('San Francisco', session('checkout.address.city'));

        $this->get('/checkout/review')
            ->assertOk()
            ->assertSee('Standard')
            ->assertSee('$40.00')
            ->assertSee('$45.00')
            ->assertSee('Test payment');

        $response = $this->post('/checkout/place', [
            'shipping_method_id' => $this->standard->id,
            'payment_method' => 'fake',
            'expected_total' => 4500,
            'customer_note' => 'Gift wrap please',
        ]);

        $order = Order::query()->sole();
        $response->assertRedirect(route('payments.fake.show', $order));

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame('jane@example.com', $order->email);
        $this->assertNull($order->user_id);
        $this->assertSame(4500, $order->total);
        $this->assertSame((string) (Order::NUMBER_OFFSET + $order->id), $order->number);
        $this->assertSame('Gift wrap please', $order->customer_note);
        $this->assertSame('Canvas Tote', $order->items()->sole()->name);
        $this->assertSame(3, $this->product->fresh()->quantity, 'Stock is reserved when the order is placed.');
        $this->assertModelMissing($cart);

        $this->get(route('payments.fake.show', $order))->assertOk()->assertSee('$45.00');
        $this->post(route('payments.fake.complete', $order))->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertNull($order->expires_at);

        Mail::assertQueued(OrderConfirmation::class, fn ($mail) => $mail->hasTo('jane@example.com'));
        Mail::assertQueued(NewOrderAlert::class, fn ($mail) => $mail->hasTo('owner@example.com'));

        $this->get(route('orders.show', $order))->assertOk()->assertSee('Thank you for your order!');
    }

    public function test_review_uses_the_chosen_shipping_method(): void
    {
        $express = $this->usShipping(['name' => 'Express', 'base_price' => 2000]);
        $this->actingAs($user = User::factory()->create());
        $this->fillCart($user);

        $this->withCheckoutAddress()
            ->get(route('checkout.review', ['shipping' => $express->id]))
            ->assertOk()
            ->assertSee('$60.00');
    }

    public function test_tax_is_added_for_the_shipping_state(): void
    {
        TaxRate::factory()->create(['name' => 'CA sales tax', 'country_code' => 'US', 'state' => 'CA', 'rate' => '10.000', 'applies_to_shipping' => true]);
        $this->actingAs($user = User::factory()->create());
        $this->fillCart($user);

        // (40.00 + 5.00) × 10 % = 4.50
        $this->withCheckoutAddress()
            ->get('/checkout/review')
            ->assertOk()
            ->assertSee('CA sales tax (10%)')
            ->assertSee('$4.50')
            ->assertSee('$49.50');

        $this->post('/checkout/place', [
            'shipping_method_id' => $this->standard->id,
            'payment_method' => 'fake',
            'expected_total' => 4950,
        ]);

        $order = Order::query()->sole();
        $this->assertSame(450, $order->tax_total);
        $this->assertSame('CA sales tax', $order->tax_name);
    }

    public function test_a_changed_total_is_rejected(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->fillCart($user);

        $this->withCheckoutAddress()
            ->post('/checkout/place', [
                'shipping_method_id' => $this->standard->id,
                'payment_method' => 'fake',
                'expected_total' => 4000,
            ])
            ->assertSessionHasErrors('total');

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(5, $this->product->fresh()->quantity);
    }

    public function test_items_that_sold_out_stop_the_checkout(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->fillCart($user, 2);
        $this->product->update(['quantity' => 1]);

        $this->withCheckoutAddress()
            ->post('/checkout/place', [
                'shipping_method_id' => $this->standard->id,
                'payment_method' => 'fake',
                'expected_total' => 4500,
            ])
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('cart');

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1, $this->product->fresh()->quantity);
    }

    public function test_countries_without_shipping_are_rejected(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->fillCart($user);

        $this->post('/checkout', $this->usAddress(['country_code' => 'FR', 'state' => '']))
            ->assertSessionHasErrors(['country_code' => 'Sorry, we do not ship to this country yet.']);
    }

    public function test_customers_can_ship_to_a_saved_address(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->fillCart($user);
        $address = Address::factory()->for($user)->create(['line1' => '9 Pier Rd', 'country_code' => 'US', 'state' => 'CA']);

        $this->get('/checkout')->assertOk()->assertSee('9 Pier Rd');

        $this->post('/checkout', ['address_id' => $address->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('checkout.review'));

        $this->assertSame('9 Pier Rd', session('checkout.address.line1'));
        $this->assertSame($user->email, session('checkout.email'));
    }

    public function test_customers_cannot_use_someone_elses_address(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->fillCart($user);
        $other = Address::factory()->create();

        $this->post('/checkout', ['address_id' => $other->id])->assertSessionHasErrors('address_id');
    }

    public function test_a_new_address_can_be_saved_to_the_address_book(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->fillCart($user);

        $this->post('/checkout', [...$this->usAddress(['line1' => '77 Ocean Ave']), 'address_id' => 'new', 'save_address' => '1'])
            ->assertSessionHasNoErrors();

        $saved = $user->addresses()->sole();
        $this->assertSame('77 Ocean Ave', $saved->line1);
        $this->assertTrue($saved->is_default);
    }

    public function test_the_order_belongs_to_the_signed_in_customer(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->fillCart($user);

        $this->withCheckoutAddress($user->email)->post('/checkout/place', [
            'shipping_method_id' => $this->standard->id,
            'payment_method' => 'fake',
            'expected_total' => 4500,
        ]);

        $order = Order::query()->sole();
        $this->assertSame($user->id, $order->user_id);

        $this->get('/account/orders')->assertOk()->assertSee('#'.$order->number);
        $this->get('/account')->assertOk()->assertSee('#'.$order->number);
    }

    public function test_an_empty_cart_cannot_check_out(): void
    {
        $this->get('/checkout')->assertRedirect(route('cart.index'));
        $this->get('/checkout/review')->assertRedirect(route('cart.index'));
    }

    public function test_review_needs_an_address_first(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->fillCart($user);

        $this->get('/checkout/review')->assertRedirect(route('checkout'));
    }

    public function test_orders_cannot_be_placed_without_a_payment_method(): void
    {
        config(['payments.fake' => false]);
        $this->actingAs($user = User::factory()->create());
        $this->fillCart($user);

        $this->withCheckoutAddress()->get('/checkout/review')->assertOk()->assertSee('Online payment is not available yet');

        $this->post('/checkout/place', [
            'shipping_method_id' => $this->standard->id,
            'payment_method' => 'fake',
            'expected_total' => 4500,
        ])->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_test_gateway_is_never_available_in_production(): void
    {
        $order = $this->placeTestOrder();

        $this->app['env'] = 'production';

        $this->assertFalse(app(FakeGateway::class)->isAvailable());
        $this->assertArrayNotHasKey('fake', app(PaymentGatewayManager::class)->available());
        $this->get(route('payments.fake.show', $order))->assertNotFound();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }
}
