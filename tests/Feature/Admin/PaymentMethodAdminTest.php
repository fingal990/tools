<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Payments\PaymentGatewayManager;
use App\Payments\PaymentSettings;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 设置 → 支付方式：开关、密钥、测试连接、测试付款和权限。
 */
class PaymentMethodAdminTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'sk_test_51AbCdEfGhIjKlMnOpQrStUv4242';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['payments.stripe.secret_key' => null, 'payments.stripe.webhook_secret' => null, 'payments.paypal.client_id' => null, 'payments.paypal.client_secret' => null, 'payments.fake' => false]);
        $this->app->forgetInstance(PaymentSettings::class);
        app(PaymentSettings::class)->apply();
        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    public function test_the_page_lists_every_method_without_showing_keys(): void
    {
        config(['payments.stripe.secret_key' => 'sk_test_fromenv9999']);

        $this->get('/admin/payments')
            ->assertOk()
            ->assertSee('Stripe')
            ->assertSee('PayPal')
            ->assertSee('银行转账（T/T）')
            ->assertSee('测试支付')
            ->assertSee('sk_test_••••9999')
            ->assertSee('来自服务器配置文件')
            ->assertSee(route('webhooks.stripe'))
            ->assertDontSee('sk_test_fromenv9999');
    }

    public function test_a_stripe_key_is_saved_encrypted_and_offered_at_checkout(): void
    {
        $this->put('/admin/payments/stripe', ['stripe' => ['is_enabled' => '1', 'secret_key' => self::KEY, 'current_password' => 'password']])
            ->assertRedirect(route('admin.payments.index').'#payment-stripe')
            ->assertSessionHasNoErrors();

        $raw = DB::table('payment_methods')->where('code', 'stripe')->value('credentials');
        $this->assertStringNotContainsString(self::KEY, $raw);
        $this->assertSame(self::KEY, config('payments.stripe.secret_key'));
        $this->assertArrayHasKey('stripe', app(PaymentGatewayManager::class)->available());

        $this->get('/admin/payments')->assertSee('sk_test_••••4242')->assertSee('后台填写')->assertDontSee(self::KEY);

        // 留空不修改，也不用输密码
        $this->put('/admin/payments/stripe', ['stripe' => ['is_enabled' => '0', 'secret_key' => '']])->assertSessionHasNoErrors();
        $this->assertSame(self::KEY, config('payments.stripe.secret_key'));
        $this->assertArrayNotHasKey('stripe', app(PaymentGatewayManager::class)->available());

        // 清除后改回 .env（这里 .env 没有）
        $this->put('/admin/payments/stripe', ['stripe' => ['is_enabled' => '0', 'clear' => ['secret_key'], 'current_password' => 'password']])->assertSessionHasNoErrors();
        $this->assertNull(config('payments.stripe.secret_key'));
        $this->assertSame(Admin::query()->sole()->id, PaymentMethod::query()->find('stripe')->updated_by);
    }

    public function test_keys_are_checked(): void
    {
        $this->put('/admin/payments/stripe', ['stripe' => ['secret_key' => 'pk_test_publishable', 'current_password' => 'password']])
            ->assertSessionHasErrors('stripe.secret_key');

        // 改密钥要输入密码，输错也不行
        $this->put('/admin/payments/stripe', ['stripe' => ['secret_key' => self::KEY]])->assertSessionHasErrors('stripe.current_password');
        $this->put('/admin/payments/stripe', ['stripe' => ['secret_key' => self::KEY, 'current_password' => 'wrong']])->assertSessionHasErrors('stripe.current_password');

        // 没有密钥不能开启
        $this->put('/admin/payments/stripe', ['stripe' => ['is_enabled' => '1']])->assertSessionHasErrors('stripe.is_enabled');
        $this->put('/admin/payments/paypal', ['paypal' => ['is_enabled' => '1', 'mode' => 'sandbox', 'client_id' => 'AbCdEfGhIjKl', 'current_password' => 'password']])
            ->assertSessionHasErrors('paypal.is_enabled');
        $this->put('/admin/payments/bank_transfer', ['bank_transfer' => ['is_enabled' => '1', 'days' => 7]])->assertSessionHasErrors('bank_transfer.is_enabled');
        $this->put('/admin/payments/bank_transfer', ['bank_transfer' => ['days' => 0]])->assertSessionHasErrors('bank_transfer.days');

        $this->assertSame(0, PaymentMethod::query()->count());
        // 出错后密钥不留在会话里
        $this->assertNull(session()->getOldInput('stripe.secret_key'));
    }

    public function test_paypal_and_bank_transfer_can_be_set_up(): void
    {
        app(StoreSettings::class)->save(['quote_bank_info' => "Bank: HSBC\nSWIFT: HSBCHKHH"]);

        $this->put('/admin/payments/paypal', ['paypal' => ['is_enabled' => '1', 'mode' => 'live', 'client_id' => 'AbCdEfGhIjKlMn', 'client_secret' => 'SeCrEt_1234567890', 'current_password' => 'password']])
            ->assertSessionHasNoErrors();
        $this->put('/admin/payments/bank_transfer', ['bank_transfer' => ['is_enabled' => '1', 'days' => 10, 'instructions' => 'Include the order number.']])
            ->assertSessionHasNoErrors();

        $this->assertSame('live', config('payments.paypal.mode'));
        $this->assertSame(['days' => 10, 'instructions' => 'Include the order number.', 'remind_hours' => 24], app(PaymentSettings::class)->options('bank_transfer'));
        $this->assertSame(['paypal', 'bank_transfer'], array_keys(app(PaymentGatewayManager::class)->available()));

        $this->get('/admin/payments')->assertOk()->assertSee('HSBCHKHH')->assertSee('正式收款')->assertDontSee('SeCrEt_1234567890');
    }

    public function test_bank_transfer_reminder_hours_default_to_24_and_can_be_changed(): void
    {
        $this->get('/admin/payments')
            ->assertOk()
            ->assertSee('到期前多少小时提醒')
            ->assertSee('name="bank_transfer[remind_hours]"', false)
            ->assertSee('value="24"', false);

        $this->put('/admin/payments/bank_transfer', ['bank_transfer' => ['days' => 7, 'remind_hours' => 12]])->assertSessionHasNoErrors();

        $this->assertSame(12, app(PaymentSettings::class)->options('bank_transfer')['remind_hours']);
        $this->get('/admin/payments')->assertSee('value="12"', false);
    }

    public function test_the_reminder_must_come_before_the_deadline(): void
    {
        $this->put('/admin/payments/bank_transfer', ['bank_transfer' => ['days' => 7, 'remind_hours' => 0]])->assertSessionHasErrors('bank_transfer.remind_hours');
        $this->put('/admin/payments/bank_transfer', ['bank_transfer' => ['days' => 2, 'remind_hours' => 48]])
            ->assertSessionHasErrors(['bank_transfer.remind_hours' => '到期提醒要早于付款期限：付款期限是 2 天（48 小时），请填 1 到 47 之间的小时数。']);
        $this->put('/admin/payments/bank_transfer', ['bank_transfer' => ['days' => 2, 'remind_hours' => 47]])->assertSessionHasNoErrors();

        $this->assertSame(47, app(PaymentSettings::class)->options('bank_transfer')['remind_hours']);
    }

    public function test_connection_test_for_stripe(): void
    {
        config(['payments.stripe.secret_key' => self::KEY]);
        Http::fake(['api.stripe.com/v1/account' => Http::response([
            'id' => 'acct_123', 'country' => 'HK', 'default_currency' => 'usd', 'charges_enabled' => true,
            'settings' => ['dashboard' => ['display_name' => 'Bright LED']],
        ])]);

        $this->post('/admin/payments/stripe/test-connection')->assertRedirect(route('admin.payments.index').'#payment-stripe');

        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://api.stripe.com/v1/account' && $request->hasHeader('Authorization', 'Bearer '.self::KEY));
        $this->get('/admin/payments')
            ->assertSee('测试连接：连接成功')
            ->assertSee('Bright LED · acct_123')
            ->assertSee('测试（不会真实扣款）')
            ->assertSee('未填写：顾客付款后');
    }

    public function test_a_rejected_stripe_key_is_explained_without_showing_it(): void
    {
        config(['payments.stripe.secret_key' => self::KEY]);
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'Invalid API Key provided: '.self::KEY]], 401)]);

        $this->post('/admin/payments/stripe/test-connection');

        $this->get('/admin/payments')
            ->assertSee('Stripe 拒绝了这个 Secret Key')
            ->assertSee('Invalid API Key provided')
            ->assertDontSee(self::KEY);
    }

    public function test_connection_test_for_paypal(): void
    {
        config(['payments.paypal.client_id' => 'AbCdEfGhIjKl', 'payments.paypal.client_secret' => 'secret-value-123']);
        Http::fake(['api-m.sandbox.paypal.com/v1/oauth2/token' => Http::sequence()
            ->push(['access_token' => 'A21', 'app_id' => 'APP-80W284485P519543T', 'expires_in' => 32400])
            ->push(['error' => 'invalid_client', 'error_description' => 'Client Authentication failed'], 401)]);

        $this->post('/admin/payments/paypal/test-connection');
        $this->get('/admin/payments')->assertSee('连接成功：Client ID 和 Secret 有效')->assertSee('APP-80W284485P519543T')->assertSee('沙箱（测试');

        $this->post('/admin/payments/paypal/test-connection');
        $this->get('/admin/payments')->assertSee('PayPal 拒绝了 Client ID 和 Secret')->assertDontSee('secret-value-123');
    }

    public function test_bank_transfer_check_asks_for_bank_details(): void
    {
        $this->post('/admin/payments/bank_transfer/test-connection');
        $this->get('/admin/payments')->assertSee('还没有填写银行信息');

        app(StoreSettings::class)->save(['quote_bank_info' => "Bank: HSBC\nAccount: 123"]);
        $this->post('/admin/payments/bank_transfer/test-connection');
        $this->get('/admin/payments')->assertSee('银行信息已填写')->assertSee('2 行（Bank、Account）');
    }

    public function test_a_stripe_test_payment_does_not_create_an_order(): void
    {
        config(['payments.stripe.secret_key' => self::KEY]);
        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_admin', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_admin']),
            'api.stripe.com/v1/checkout/sessions/cs_test_admin' => Http::response([
                'id' => 'cs_test_admin', 'payment_status' => 'paid', 'amount_total' => 100, 'currency' => 'usd', 'metadata' => ['admin_test' => '1'],
            ]),
        ]);

        $this->post('/admin/payments/stripe/test-payment')->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_admin');

        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request['line_items'][0]['price_data']['unit_amount'] === 100
            && $request['metadata']['admin_test'] === '1'
            && str_starts_with($request['success_url'], route('admin.payments.test-return', 'stripe')));

        // 别的会话号不算
        $this->get(route('admin.payments.test-return', 'stripe').'?session_id=cs_test_other');
        $this->get('/admin/payments')->assertSee('这不是刚才发起的测试付款');

        $this->post('/admin/payments/stripe/test-payment');
        $this->get(route('admin.payments.test-return', 'stripe').'?session_id=cs_test_admin');
        $this->get('/admin/payments')->assertSee('测试付款：测试付款成功：1.00 USD');

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_live_keys_cannot_make_test_payments(): void
    {
        config(['payments.stripe.secret_key' => 'sk_live_51AbCdEfGhIjKlMn', 'payments.paypal.client_id' => 'AbCdEfGhIjKl', 'payments.paypal.client_secret' => 'secret', 'payments.paypal.mode' => 'live']);

        $this->get('/admin/payments')->assertSee('只能用测试密钥（sk_test_）做测试付款')->assertSee('只能在沙箱模式下做测试付款');

        $this->post('/admin/payments/stripe/test-payment')->assertRedirect(route('admin.payments.index').'#payment-stripe');
        $this->post('/admin/payments/paypal/test-payment')->assertRedirect(route('admin.payments.index').'#payment-paypal');

        Http::assertNothingSent();
    }

    public function test_a_paypal_sandbox_test_payment(): void
    {
        config(['payments.paypal.client_id' => 'AbCdEfGhIjKl', 'payments.paypal.client_secret' => 'secret', 'payments.paypal.mode' => 'sandbox']);
        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'A21', 'expires_in' => 32400]),
            'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'PP-TEST-1', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PP-TEST-1']]]),
            'api-m.sandbox.paypal.com/v2/checkout/orders/PP-TEST-1/capture' => Http::response([
                'status' => 'COMPLETED',
                'purchase_units' => [['payments' => ['captures' => [['status' => 'COMPLETED', 'custom_id' => 'admin-test', 'amount' => ['value' => '1.00', 'currency_code' => 'USD']]]]]],
            ]),
        ]);

        $this->post('/admin/payments/paypal/test-payment')->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=PP-TEST-1');
        $this->get(route('admin.payments.test-return', 'paypal').'?token=PP-TEST-1');

        $this->get('/admin/payments')->assertSee('测试付款成功：1.00 USD');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_stripe_webhook_time_is_recorded_and_test_events_are_ignored(): void
    {
        config(['payments.stripe.webhook_secret' => 'whsec_test']);
        $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_x', 'metadata' => ['admin_test' => '1']]]]);
        $sign = fn (string $body) => 't='.time().',v1='.hash_hmac('sha256', time().'.'.$body, 'whsec_test');

        $this->call('POST', '/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't=1,v1=bad', 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
        $this->assertNull(Cache::get(PaymentSettings::STRIPE_WEBHOOK_KEY));

        $this->call('POST', '/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sign($payload), 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
        $this->assertNotNull(Cache::get(PaymentSettings::STRIPE_WEBHOOK_KEY));
    }

    public function test_managers_cannot_open_payment_settings(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');

        $this->get('/admin/payments')->assertForbidden();
        $this->get('/admin')->assertOk()->assertDontSee(route('admin.payments.index'), false);
        $this->put('/admin/payments/fake', ['fake' => ['is_enabled' => '1']])->assertForbidden();
    }

    public function test_view_only_admins_cannot_change_or_test(): void
    {
        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::PaymentsView])->create(), 'admin');

        $this->get('/admin/payments')->assertOk()->assertSee('只读：')->assertDontSee('保存 Stripe 设置');
        $this->put('/admin/payments/fake', ['fake' => ['is_enabled' => '1']])->assertForbidden();
        $this->post('/admin/payments/stripe/test-connection')->assertForbidden();
        $this->post('/admin/payments/stripe/test-payment')->assertForbidden();
    }
}
