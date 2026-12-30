<?php

namespace Tests\Feature\Payments;

use App\Enums\OrderStatus;
use App\Mail\BankTransferInstructions;
use App\Mail\BankTransferOrderAlert;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Payments\BankTransferGateway;
use App\Payments\PaymentSettings;
use App\Services\OrderService;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * 银行转账（T/T）：结账、订单页的银行信息、邮件、付款期限。
 */
class BankTransferTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['shop.order_notification_email' => 'sales@shop.example', 'payments.fake' => true]);
        app(StoreSettings::class)->save(['quote_bank_info' => "Beneficiary: Bright LED Ltd\nSWIFT/BIC Code: CHASHKHH\nAccount Number: 63007963759"]);
        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 7, 'instructions' => 'Bank charges are paid by the buyer.']]);
    }

    private function checkoutReview(): array
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => 2000, 'quantity' => 5, 'weight' => 500]);
        $cart = Cart::query()->create(['user_id' => $user->id]);
        $cart->items()->create(['product_id' => $product->id, 'quantity' => 2]);
        $method = $this->usShipping();
        $this->actingAs($user)->withSession(['checkout' => ['email' => $user->email, 'address' => $this->usAddress(), 'address_id' => null]]);

        return [$product, $method];
    }

    public function test_customers_can_order_and_see_the_bank_details(): void
    {
        [$product, $method] = $this->checkoutReview();

        $this->get('/checkout/review')
            ->assertOk()
            ->assertSee('Bank transfer (T/T)')
            ->assertSee('Pay by bank transfer within 7 days.');

        $response = $this->post('/checkout/place', ['shipping_method_id' => $method->id, 'payment_method' => 'bank_transfer', 'expected_total' => 4500]);

        $order = Order::query()->sole();
        $response->assertRedirect(route('orders.show', $order));
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame('bank_transfer', $order->payment_method);
        $this->assertTrue($order->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));
        $this->assertSame(3, $product->fresh()->quantity, 'Stock stays reserved while waiting for the transfer.');

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Please pay by bank transfer')
            ->assertSee('CHASHKHH')
            ->assertSee('63007963759')
            ->assertSee('Order #'.$order->number)
            ->assertSee('$45.00')
            ->assertSee('Bank charges are paid by the buyer.')
            ->assertSee('Prefer to pay online?');

        Mail::assertQueued(BankTransferInstructions::class, fn (BankTransferInstructions $mail) => $mail->hasTo($order->email)
            && str_contains($mail->render(), 'CHASHKHH') && str_contains($mail->render(), '#'.$order->number));
        Mail::assertQueued(BankTransferOrderAlert::class, fn (BankTransferOrderAlert $mail) => $mail->hasTo('sales@shop.example'));
    }

    public function test_the_customer_can_still_pay_online_instead(): void
    {
        $order = $this->placeTestOrder(gateway: 'bank_transfer');

        $this->post(route('orders.pay', $order), ['payment_method' => 'fake'])->assertRedirect(route('payments.fake.show', $order));
        $this->post(route('payments.fake.complete', $order));

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_bank_transfer_is_hidden_when_off_or_without_bank_details(): void
    {
        $this->checkoutReview();

        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => false]);
        $this->get('/checkout/review')->assertOk()->assertDontSee('Bank transfer (T/T)');

        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true]);
        app(StoreSettings::class)->save(['quote_bank_info' => null]);
        $this->get('/checkout/review')->assertOk()->assertDontSee('Bank transfer (T/T)');
    }

    public function test_unpaid_transfers_are_canceled_after_the_deadline(): void
    {
        $product = Product::factory()->create(['price' => 2000, 'quantity' => 10]);
        $order = $this->placeTestOrder(product: $product, gateway: 'bank_transfer');
        app(BankTransferGateway::class)->start($order);
        $this->assertSame(8, $product->fresh()->quantity);

        $this->travel(6)->days();
        app(OrderService::class)->expireUnpaid();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);

        $this->travel(2)->days();
        app(OrderService::class)->expireUnpaid();
        $this->assertSame(OrderStatus::Canceled, $order->fresh()->status);
        $this->assertSame(10, $product->fresh()->quantity);
    }
}
