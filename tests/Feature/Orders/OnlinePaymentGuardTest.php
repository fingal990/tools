<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Models\Admin;
use App\Models\Order;
use App\Models\User;
use App\Payments\PaymentSettings;
use App\Services\OrderService;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * Orders paid by bank transfer in parts (staff-created orders, or any order with money received)
 * show the bank details and the amount due, never the online payment buttons.
 */
class OnlinePaymentGuardTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['payments.fake' => true]);
        app(StoreSettings::class)->save(['quote_bank_info' => "Beneficiary: Bright LED Ltd\nSWIFT/BIC Code: CHASHKHH"]);
        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 7]]);
    }

    private function record(Order $order, int $amount): void
    {
        app(OrderService::class)->recordManualPayment($order, $amount, now(), null, null, Admin::factory()->create());
    }

    public function test_an_order_with_money_received_shows_only_the_bank_details_and_the_amount_due(): void
    {
        $order = $this->placeTestOrder();
        $this->get(route('orders.show', $order))->assertSee(route('orders.pay', $order), false);

        $this->record($order, 1000);

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Please pay by bank transfer')
            ->assertSee('CHASHKHH')
            ->assertSeeInOrder(['Amount due', '$35.00', 'Received so far', '$10.00'])
            ->assertDontSee(route('orders.pay', $order), false)
            ->assertDontSee('Prefer to pay online?')
            ->assertDontSee('This order is waiting for payment');

        $this->post(route('orders.pay', $order), ['payment_method' => 'fake'])
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHasErrors('payment');
        $this->assertSame('bank_transfer', $order->fresh()->payment_method);

        $this->get(route('payments.fake.show', $order))->assertNotFound();
        $this->post(route('payments.fake.complete', $order))->assertNotFound();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_staff_created_orders_ask_for_the_deposit_first_then_the_balance(): void
    {
        $order = $this->placeTestOrder(gateway: 'bank_transfer');
        $order->update(['source' => Order::SOURCE_ADMIN, 'deposit_amount' => 1350, 'expires_at' => null]);

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Please pay by bank transfer')
            ->assertSeeInOrder(['Deposit due', '$13.50'])
            ->assertSee('We start production when the deposit arrives')
            // The balance is what is left after the deposit, not the whole total.
            ->assertSeeInOrder(['Order total', '$45.00', 'Deposit', '$13.50', 'Balance, due before shipping', '$31.50'])
            ->assertDontSee('Balance due')
            ->assertDontSee(route('orders.pay', $order), false);

        $this->post(route('orders.pay', $order), ['payment_method' => 'fake'])->assertSessionHasErrors('payment');
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);

        $this->record($order, 1350);

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('In production')
            ->assertSee('We have received your deposit')
            ->assertSeeInOrder(['Balance due', '$31.50'])
            ->assertDontSee(route('orders.pay', $order), false);

        $this->record($order->fresh(), 3150);

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Thank you for your order!')
            ->assertDontSee('Please pay by bank transfer');
    }

    public function test_the_account_order_list_shows_in_production(): void
    {
        $customer = User::factory()->create();
        $order = $this->placeTestOrder($customer, gateway: 'bank_transfer');
        $order->update(['deposit_amount' => 1350]);
        $this->record($order, 1350);

        $this->actingAs($customer)->get('/account/orders')->assertOk()->assertSee('#'.$order->number)->assertSee('In production');
    }
}
