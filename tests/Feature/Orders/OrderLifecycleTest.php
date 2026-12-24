<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Mail\NewOrderAlert;
use App\Mail\OrderConfirmation;
use App\Mail\OrderShipped;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private OrderService $orders;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->orders = app(OrderService::class);
    }

    public function test_unpaid_orders_expire_and_release_their_stock(): void
    {
        $product = Product::factory()->create(['quantity' => 5]);
        $order = $this->placeTestOrder(product: $product, quantity: 2);
        $this->assertSame(3, $product->fresh()->quantity);

        $this->artisan('orders:expire-unpaid')->assertSuccessful();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status, 'Not expired yet.');

        $this->travel(config('payments.pending_order_minutes') + 1)->minutes();
        $this->artisan('orders:expire-unpaid')->expectsOutput('Canceled 1 unpaid order.')->assertSuccessful();

        $order->refresh();
        $this->assertSame(OrderStatus::Canceled, $order->status);
        $this->assertSame(5, $product->fresh()->quantity);
        $this->assertFalse($order->isAwaitingPayment());
    }

    public function test_canceling_restocks_variants(): void
    {
        $variant = ProductVariant::factory()->create(['quantity' => 4]);
        $order = $this->placeTestOrder(quantity: 1, variant: $variant);
        $this->assertSame(3, $variant->fresh()->quantity);

        $this->orders->cancel($order);

        $this->assertSame(4, $variant->fresh()->quantity);
    }

    public function test_canceling_twice_does_not_restock_twice(): void
    {
        $product = Product::factory()->create(['quantity' => 5]);
        $order = $this->placeTestOrder(product: $product, quantity: 2);

        $this->orders->cancel($order);

        $this->expectException(InvalidArgumentException::class);

        try {
            $this->orders->cancel($order);
        } finally {
            $this->assertSame(5, $product->fresh()->quantity);
        }
    }

    public function test_canceling_a_paid_order_reminds_to_refund(): void
    {
        $order = $this->placeTestOrder();
        $this->orders->markPaid($order, 'stripe', 'cs_1', $order->total, 'USD');

        $this->orders->cancel($order, 'Customer asked.');

        $this->assertSame('Customer asked. Refund the payment in Stripe.', $order->history()->latest('id')->first()->note);
    }

    public function test_shipping_emails_the_tracking_details(): void
    {
        $order = $this->placeTestOrder();
        $this->orders->markPaid($order, 'fake', 'test-1', $order->total, 'USD');

        $this->orders->ship($order, '1Z999', 'https://track.example.com/1Z999');

        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $this->assertSame('1Z999', $order->tracking_number);
        $this->assertNotNull($order->shipped_at);
        Mail::assertQueued(OrderShipped::class, fn ($mail) => $mail->hasTo($order->email));

        $this->orders->complete($order);
        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);
    }

    public function test_unpaid_orders_cannot_be_shipped(): void
    {
        $order = $this->placeTestOrder();

        $this->expectException(InvalidArgumentException::class);

        $this->orders->ship($order);
    }

    public function test_the_status_history_is_recorded(): void
    {
        $order = $this->placeTestOrder();
        $this->orders->markPaid($order, 'fake', 'test-1', $order->total, 'USD');
        $this->orders->ship($order);

        $this->assertSame(
            [OrderStatus::Pending, OrderStatus::Paid, OrderStatus::Shipped],
            $order->history()->pluck('to_status')->all(),
        );
    }

    public function test_the_order_page_is_reached_by_its_token(): void
    {
        $order = $this->placeTestOrder();

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('#'.$order->number)
            ->assertSee('This order is waiting for payment')
            ->assertSee('1 Market St');

        $this->get('/orders/'.str_repeat('a', 40))->assertNotFound();
        $this->get('/orders/'.$order->id)->assertNotFound();
    }

    public function test_customers_only_see_their_own_orders(): void
    {
        $customer = User::factory()->create();
        $mine = $this->placeTestOrder($customer);
        $theirs = $this->placeTestOrder(User::factory()->create());

        $this->actingAs($customer)
            ->get('/account/orders')
            ->assertOk()
            ->assertSee('#'.$mine->number)
            ->assertDontSee('#'.$theirs->number);
    }

    public function test_order_emails_render(): void
    {
        $order = $this->placeTestOrder();
        $order->update(['tracking_number' => '1Z999', 'tracking_url' => 'https://track.example.com/1Z999']);

        $confirmation = (new OrderConfirmation($order))->render();
        $this->assertStringContainsString("#{$order->number}", $confirmation);
        $this->assertStringContainsString('$45.00', $confirmation);
        $this->assertStringContainsString('San Francisco', $confirmation);

        $this->assertStringContainsString('1Z999', (new OrderShipped($order))->render());
        $this->assertStringContainsString("/admin/orders/{$order->id}", (new NewOrderAlert($order))->render());
    }
}
