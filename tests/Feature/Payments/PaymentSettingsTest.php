<?php

namespace Tests\Feature\Payments;

use App\Models\Cart;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use App\Payments\PaymentGatewayManager;
use App\Payments\PaymentSettings;
use App\Payments\StripeGateway;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * 设置 → 支付方式 的存储：开关、加密密钥、.env 作为默认值。
 */
class PaymentSettingsTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();
    }

    /**
     * A fresh settings instance, as on the next request after .env changed.
     */
    private function settings(array $env = []): PaymentSettings
    {
        config($env);
        $this->app->forgetInstance(PaymentSettings::class);
        $settings = $this->app->make(PaymentSettings::class);
        $settings->apply();

        return $settings;
    }

    private function gateways(): array
    {
        return array_keys(app(PaymentGatewayManager::class)->available());
    }

    public function test_without_saved_settings_the_env_decides_as_before(): void
    {
        $this->settings([
            'payments.stripe.secret_key' => 'sk_test_env',
            'payments.paypal.client_id' => 'id',
            'payments.paypal.client_secret' => 'secret',
            'payments.fake' => true,
        ]);

        $this->assertSame(['stripe', 'paypal', 'fake'], $this->gateways());

        $this->settings(['payments.fake' => false, 'payments.paypal.client_secret' => null]);
        $this->assertSame(['stripe'], $this->gateways());
    }

    public function test_saved_keys_win_over_the_env_and_are_encrypted(): void
    {
        $settings = $this->settings(['payments.stripe.secret_key' => 'sk_test_fromenv1234']);
        $this->assertSame('env', $settings->source('stripe', 'secret_key'));

        $settings->save('stripe', ['is_enabled' => true, 'credentials' => ['secret_key' => 'sk_test_fromadmin5678', 'webhook_secret' => '']]);

        $this->assertSame('sk_test_fromadmin5678', config('payments.stripe.secret_key'));
        $this->assertSame('database', $settings->source('stripe', 'secret_key'));
        $this->assertSame('sk_test_••••5678', $settings->masked('stripe', 'secret_key'));
        $this->assertNull($settings->source('stripe', 'webhook_secret'));

        // 数据库和缓存里都只有密文
        $raw = DB::table('payment_methods')->where('code', 'stripe')->value('credentials');
        $this->assertStringNotContainsString('sk_test_fromadmin5678', $raw);
        $this->assertStringNotContainsString('sk_test_fromadmin5678', serialize(Cache::get(PaymentSettings::CACHE_KEY)));

        // 下一个请求（新实例，config 又是 .env 的值）也读得到
        $settings = $this->settings(['payments.stripe.secret_key' => 'sk_test_fromenv1234']);
        $this->assertSame('sk_test_fromadmin5678', $settings->value('stripe', 'secret_key'));

        // 留空不修改；清除后回到 .env 的值
        $settings->save('stripe', ['credentials' => ['secret_key' => '']]);
        $this->assertSame('sk_test_fromadmin5678', config('payments.stripe.secret_key'));

        $settings->save('stripe', ['clear' => ['secret_key']]);
        $this->assertSame('sk_test_fromenv1234', config('payments.stripe.secret_key'));
        $this->assertSame('env', $settings->source('stripe', 'secret_key'));
    }

    public function test_switched_off_methods_are_not_offered(): void
    {
        $settings = $this->settings(['payments.fake' => true, 'payments.stripe.secret_key' => 'sk_test_1']);
        $settings->save('fake', ['is_enabled' => false]);

        $this->assertSame(['stripe'], $this->gateways());

        $user = User::factory()->create();
        $cart = Cart::query()->create(['user_id' => $user->id]);
        $cart->items()->create(['product_id' => Product::factory()->create(['price' => 2000])->id, 'quantity' => 1]);
        $method = $this->usShipping();

        $this->actingAs($user)
            ->withSession(['checkout' => ['email' => $user->email, 'address' => $this->usAddress(), 'address_id' => null]])
            ->get('/checkout/review')
            ->assertOk()
            ->assertDontSee('Test payment')
            ->assertSee('Credit or debit card');

        $this->post('/checkout/place', ['shipping_method_id' => $method->id, 'payment_method' => 'fake', 'expected_total' => 9999])
            ->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_switched_off_methods_are_not_offered_on_the_order_page(): void
    {
        $settings = $this->settings(['payments.fake' => true]);
        $order = $this->placeTestOrder();
        $settings->save('fake', ['is_enabled' => false]);

        $this->get(route('orders.show', $order))->assertOk()->assertDontSee('name="payment_method"', false);
        $this->post(route('orders.pay', $order), ['payment_method' => 'fake'])->assertSessionHasErrors('payment_method');
    }

    public function test_a_payment_started_before_the_switch_still_completes(): void
    {
        $settings = $this->settings(['payments.stripe.secret_key' => 'sk_test_1']);
        $order = $this->placeTestOrder(gateway: 'stripe');
        $order->payments()->create(['gateway' => 'stripe', 'reference' => 'cs_test_1', 'amount' => $order->total, 'currency' => $order->currency, 'status' => 'pending']);

        $settings->save('stripe', ['is_enabled' => false]);
        $this->assertNotContains('stripe', $this->gateways());

        Http::fake(['api.stripe.com/v1/checkout/sessions/cs_test_1' => Http::response([
            'id' => 'cs_test_1', 'payment_status' => 'paid', 'amount_total' => $order->total, 'currency' => 'usd',
            'metadata' => ['order_id' => (string) $order->id],
        ])]);

        $this->get(route('payments.stripe.return', $order).'?session_id=cs_test_1')->assertRedirect(route('orders.show', $order));
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_keys_that_cannot_be_decrypted_count_as_not_set(): void
    {
        $this->settings(['payments.stripe.secret_key' => null]);
        $other = new Encrypter(random_bytes(32), 'aes-256-cbc');
        DB::table('payment_methods')->insert([
            'code' => 'stripe',
            'is_enabled' => true,
            'credentials' => $other->encrypt(json_encode(['secret_key' => 'sk_test_lost']), false),
        ]);
        Cache::forget(PaymentSettings::CACHE_KEY);

        $settings = $this->settings();

        $this->assertTrue($settings->decryptFailed('stripe'));
        $this->assertNull($settings->value('stripe', 'secret_key'));
        $this->assertFalse(app(StripeGateway::class)->isConfigured());
        $this->get('/')->assertOk();
    }

    public function test_bank_transfer_is_off_until_switched_on(): void
    {
        $settings = $this->settings();

        $this->assertFalse($settings->isEnabled('bank_transfer'));
        $this->assertSame(['days' => 7, 'instructions' => null, 'remind_hours' => 24], $settings->options('bank_transfer'));

        $settings->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 99, 'instructions' => 'Swift only']]);

        $this->assertTrue($settings->isEnabled('bank_transfer'));
        $this->assertSame(['days' => 60, 'instructions' => 'Swift only', 'remind_hours' => 24], $settings->options('bank_transfer'));
        $this->assertTrue(PaymentMethod::query()->find('bank_transfer')->is_enabled);
    }

    public function test_the_payment_reminder_always_comes_before_the_deadline(): void
    {
        $settings = $this->settings();

        // Saved before the reminder existed: a 1-day window with the default 24 hours.
        $settings->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 1]]);
        $this->assertSame(23, $settings->options('bank_transfer')['remind_hours']);

        $settings->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 7, 'remind_hours' => 0]]);
        $this->assertSame(1, $settings->options('bank_transfer')['remind_hours']);
    }

    public function test_paypal_mode_can_be_saved(): void
    {
        $settings = $this->settings(['payments.paypal.mode' => 'sandbox']);

        $settings->save('paypal', ['mode' => 'live']);
        $this->assertSame('live', config('payments.paypal.mode'));

        $settings->save('paypal', ['mode' => null]);
        $this->assertSame('sandbox', config('payments.paypal.mode'));
    }
}
