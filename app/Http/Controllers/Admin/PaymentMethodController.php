<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\PaymentMethodRequest;
use App\Models\PaymentMethod;
use App\Payments\PaymentException;
use App\Payments\PaymentGatewayManager;
use App\Payments\PaymentSettings;
use App\Payments\PaymentTester;
use App\Support\StoreSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * 设置 → 支付方式：开关、密钥（加密保存）、测试连接和测试付款。
 */
class PaymentMethodController extends AdminController
{
    /**
     * 名称、一句说明（后台用）。顺序就是页面上的顺序。
     */
    public const METHODS = [
        'stripe' => ['Stripe', '信用卡、借记卡、Apple Pay 和 Google Pay。顾客在 Stripe 的付款页付款，钱进你的 Stripe 账户。'],
        'paypal' => ['PayPal', '顾客登录 PayPal 付款，也可以在 PayPal 页面用银行卡付款。'],
        'bank_transfer' => ['银行转账（T/T）', '适合大额订单。顾客下单后看到你的银行信息，到账后在订单页点「确认收款」。'],
        'fake' => ['测试支付', '不经过任何支付平台，点一下就标记为已付款，用来试用结账流程。正式环境永远不显示。'],
    ];

    public function index(PaymentGatewayManager $gateways, PaymentSettings $settings, PaymentTester $tester, StoreSettings $store): View
    {
        $this->authorize('viewAny', PaymentMethod::class);

        $all = $gateways->all();
        $methods = [];

        foreach (self::METHODS as $code => [$name, $summary]) {
            $gateway = $all[$code] ?? null;

            if ($gateway === null) {
                continue;
            }

            // 从没在后台保存过、也没配置的方式，开关显示为关（和结账页一致）
            $enabled = $settings->hasRow($code) ? $settings->isEnabled($code) : ($settings->isEnabled($code) && $gateway->isConfigured());

            $methods[$code] = [
                'code' => $code,
                'name' => $name,
                'summary' => $summary,
                'enabled' => $enabled,
                'configured' => $gateway->isConfigured(),
                'available' => $gateway->isAvailable(),
                'mode' => $this->mode($code, $settings),
                'paypal_mode' => $settings->paypalMode(),
                'fields' => collect(PaymentSettings::CREDENTIALS[$code] ?? [])->keys()->mapWithKeys(fn (string $field) => [$field => [
                    'source' => $settings->source($code, $field),
                    'masked' => $settings->masked($code, $field),
                    'has_env' => $settings->envValue($code, $field) !== null,
                ]])->all(),
                'options' => $settings->options($code),
                'warnings' => $this->warnings($code, $gateway->isConfigured(), $enabled, $settings),
                'updated_by' => $settings->updatedBy($code),
                'updated_at' => $settings->updatedAt($code),
                'test_payment_blocker' => in_array($code, ['stripe', 'paypal'], true) ? $tester->testPaymentBlocker($code) : null,
            ];
        }

        $webhookAt = Cache::get(PaymentSettings::STRIPE_WEBHOOK_KEY);

        return view('admin.payments.index', [
            'methods' => $methods,
            'readonly' => ! $this->admin()->can('update', PaymentMethod::class),
            'bankInfo' => $store->bankInfo(),
            'paypalModes' => PaymentSettings::PAYPAL_MODES,
            'webhookUrl' => route('webhooks.stripe'),
            'webhookAt' => $webhookAt ? Carbon::parse($webhookAt) : null,
        ]);
    }

    public function update(PaymentMethodRequest $request, PaymentSettings $settings): RedirectResponse
    {
        $code = $request->code();
        $settings->save($code, $request->settingsData(), $this->admin());

        return $this->back($code)->with('success', self::METHODS[$code][0].' 设置已保存。');
    }

    public function testConnection(string $code, PaymentTester $tester): RedirectResponse
    {
        $this->authorize('update', PaymentMethod::class);

        return $this->back($code)->with("payment_test.{$code}", ['kind' => '测试连接', ...$tester->testConnection($code)]);
    }

    /**
     * 跳到 Stripe / PayPal 的测试付款页（只限测试密钥或沙箱），付完回到 testReturn。
     */
    public function testPayment(Request $request, string $code, PaymentTester $tester): RedirectResponse
    {
        $this->authorize('update', PaymentMethod::class);

        if ($blocker = $tester->testPaymentBlocker($code)) {
            return $this->back($code)->with("payment_test.{$code}", ['kind' => '测试付款', 'ok' => false, 'title' => $blocker, 'details' => []]);
        }

        try {
            $payment = $tester->startTestPayment(
                $code,
                route('admin.payments.test-return', $code),
                route('admin.payments.index').'#payment-'.$code,
            );
        } catch (PaymentException $e) {
            report($e);

            return $this->back($code)->with("payment_test.{$code}", ['kind' => '测试付款', 'ok' => false, 'title' => '创建测试付款失败。', 'details' => [['错误详情', $tester->safeMessage($e)]]]);
        }

        // 只认这次创建的付款，别人拼出来的链接不算
        $request->session()->put("payment_test_reference.{$code}", $payment['reference']);

        return redirect()->away($payment['url']);
    }

    public function testReturn(Request $request, string $code, PaymentTester $tester): RedirectResponse
    {
        $this->authorize('update', PaymentMethod::class);

        $expected = $request->session()->pull("payment_test_reference.{$code}");
        $reference = (string) $request->query($code === 'stripe' ? 'session_id' : 'token', '');

        if (! is_string($expected) || $reference === '' || ! hash_equals($expected, $reference)) {
            return $this->back($code)->with("payment_test.{$code}", [
                'kind' => '测试付款',
                'ok' => false,
                'title' => '这不是刚才发起的测试付款，或者已经检查过了。请重新点「测试付款」。',
                'details' => [],
            ]);
        }

        return $this->back($code)->with("payment_test.{$code}", ['kind' => '测试付款', ...$tester->finishTestPayment($code, $reference)]);
    }

    private function back(string $code): RedirectResponse
    {
        return redirect()->to(route('admin.payments.index').'#payment-'.$code);
    }

    /**
     * @return array{0: string, 1: string}|null [文字, 颜色]
     */
    private function mode(string $code, PaymentSettings $settings): ?array
    {
        return match ($code) {
            'stripe' => $settings->value('stripe', 'secret_key') === null ? null
                : ($settings->stripeIsTestMode() ? ['测试模式', 'warning'] : ['正式收款', 'success']),
            'paypal' => $settings->paypalMode() === 'live' ? ['正式收款', 'success'] : ['沙箱测试', 'warning'],
            'bank_transfer' => ['线下转账', 'info'],
            'fake' => ['只用于测试', 'gray'],
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    private function warnings(string $code, bool $configured, bool $enabled, PaymentSettings $settings): array
    {
        $warnings = [];
        $production = app()->isProduction();
        $https = str_starts_with((string) config('app.url'), 'https://');

        if ($settings->decryptFailed($code)) {
            $warnings[] = '后台保存的密钥读不出来了（可能是服务器的加密密钥被更换过），现在按未填写处理。请重新填写密钥。';
        }

        if ($enabled && ! $configured) {
            $warnings[] = match ($code) {
                'bank_transfer' => '已开启，但还没有填写银行信息（店铺设置 → 报价单），结账页不会显示。',
                'fake' => '这是正式网站，不会显示测试支付。',
                default => '已开启，但还没有填写密钥，结账页不会显示。',
            };
        }

        if ($code === 'stripe' && $configured) {
            if ($production && $settings->stripeIsTestMode()) {
                $warnings[] = '正式环境用的是测试密钥（sk_test_）：顾客付款不会真实扣款，订单却会变成已付款。上线前换成正式密钥。';
            }

            if (! $settings->stripeIsTestMode() && ! $https) {
                $warnings[] = '使用的是正式密钥，但网站地址不是 https:// 开头。请让技术人员改成 https 地址（服务器配置文件里的 APP_URL）。';
            }

            if ($enabled && $settings->value('stripe', 'webhook_secret') === null) {
                $warnings[] = '没有填写付款通知签名密钥：顾客付款后如果关掉了页面、没有回到网站，订单不会自动变成已付款。';
            }
        }

        if ($code === 'paypal' && $configured) {
            if ($production && $settings->paypalMode() === 'sandbox') {
                $warnings[] = '正式环境用的是沙箱模式：顾客付款不会真实扣款。上线前换成 Live App 的密钥并选择正式模式。';
            }

            if ($settings->paypalMode() === 'live' && ! $https) {
                $warnings[] = '使用的是正式模式，但网站地址不是 https:// 开头。请让技术人员改成 https 地址（服务器配置文件里的 APP_URL）。';
            }
        }

        if ($code === 'fake' && $enabled && ! $production) {
            $warnings[] = '测试支付已开启：顾客不用付钱就能把订单变成已付款。正式上线前请关闭。';
        }

        return $warnings;
    }
}
