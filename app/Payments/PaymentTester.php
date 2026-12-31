<?php

namespace App\Payments;

use App\Support\StoreSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * 设置 → 支付方式 的「测试连接」和「测试付款」。结果是给管理员看的中文说明，从不包含密钥。
 * 测试付款不创建订单，也不写 payments 表。
 */
class PaymentTester
{
    /**
     * Test payments charge 1.00 in the shop currency.
     */
    public const TEST_AMOUNT = 100;

    public function __construct(
        private PaymentSettings $settings,
        private StoreSettings $store,
        private StripeGateway $stripe,
        private PayPalGateway $paypal,
    ) {}

    /**
     * @return array{ok: bool, title: string, details: list<array{0: string, 1: string}>}
     */
    public function testConnection(string $code): array
    {
        try {
            return match ($code) {
                'stripe' => $this->testStripe(),
                'paypal' => $this->testPayPal(),
                'bank_transfer' => $this->testBankTransfer(),
                'fake' => $this->testFake(),
            };
        } catch (PaymentException $e) {
            report($e);

            return $this->failure($code, $e);
        }
    }

    /**
     * Why a test payment cannot be made, or null when it can.
     */
    public function testPaymentBlocker(string $code): ?string
    {
        return match ($code) {
            'stripe' => match (true) {
                ! $this->stripe->isConfigured() => '请先填写 Stripe 密钥（Secret Key）。',
                ! $this->settings->stripeIsTestMode() => '只能用测试密钥（sk_test_）做测试付款，正式密钥会真实扣款。',
                default => null,
            },
            'paypal' => match (true) {
                ! $this->paypal->isConfigured() => '请先填写 PayPal 客户端 ID（Client ID）和密钥（Secret）。',
                $this->settings->paypalMode() !== 'sandbox' => '只能在沙箱模式下做测试付款，正式模式会真实扣款。',
                default => null,
            },
            default => '这种支付方式没有测试付款。',
        };
    }

    /**
     * Starts a test payment and returns where to send the admin, plus the reference to check on return.
     *
     * @return array{url: string, reference: string}
     *
     * @throws PaymentException
     */
    public function startTestPayment(string $code, string $returnUrl, string $cancelUrl): array
    {
        $currency = (string) config('shop.currency');

        if ($code === 'stripe') {
            $session = $this->stripe->createTestSession(self::TEST_AMOUNT, $currency, $returnUrl, $cancelUrl);

            return ['url' => (string) $session['url'], 'reference' => (string) $session['id']];
        }

        $order = $this->paypal->createTestOrder(self::TEST_AMOUNT, $currency, $returnUrl, $cancelUrl);

        return ['url' => $order['approve_url'], 'reference' => $order['id']];
    }

    /**
     * Checks the test payment the admin just made.
     *
     * @return array{ok: bool, title: string, details: list<array{0: string, 1: string}>}
     */
    public function finishTestPayment(string $code, string $reference): array
    {
        try {
            if ($code === 'stripe') {
                $session = $this->stripe->retrieveSession($reference);
                $paid = ($session['payment_status'] ?? null) === 'paid' && ($session['metadata']['admin_test'] ?? null) === '1';
                $amount = $this->money((int) ($session['amount_total'] ?? 0), (string) ($session['currency'] ?? ''));

                return [
                    'ok' => $paid,
                    'title' => $paid ? "测试付款成功：{$amount}" : 'Stripe 还没有收到这笔测试付款（付款状态：'.($session['payment_status'] ?? '未知').'）。',
                    'details' => [
                        ['会话 ID', (string) ($session['id'] ?? $reference)],
                        ['金额', $amount],
                        ['说明', $paid ? 'Stripe 测试模式不会真实扣款，可以在 Stripe 后台 → 付款 里看到这笔记录。没有创建订单。' : '可以重新点「测试付款」再试一次。'],
                    ],
                ];
            }

            $capture = $this->paypal->captureOrder($reference, 'admin-test-'.$reference);
            $paid = $capture !== null && $capture['order_id'] === PayPalGateway::TEST_PAYMENT_ID;
            $amount = $capture ? $this->money((int) $capture['amount'], $capture['currency']) : '—';

            return [
                'ok' => $paid,
                'title' => $paid ? "测试付款成功：{$amount}" : 'PayPal 没有完成这笔测试付款。',
                'details' => [
                    ['PayPal 订单号', $reference],
                    ['金额', $amount],
                    ['说明', $paid ? '沙箱付款不会真实扣款，可以在 PayPal Developer → Sandbox accounts 的商家账号里看到。没有创建订单。' : '可以重新点「测试付款」再试一次。'],
                ],
            ];
        } catch (PaymentException $e) {
            report($e);

            return $this->failure($code, $e);
        }
    }

    /**
     * An error message without any of the payment keys.
     */
    public function safeMessage(Throwable $e): string
    {
        $message = trim($e->getMessage()) ?: $e::class;

        foreach (PaymentSettings::CREDENTIALS as $code => $fields) {
            foreach (array_keys($fields) as $field) {
                foreach ([$this->settings->value($code, $field), $this->settings->envValue($code, $field)] as $secret) {
                    if (filled($secret) && mb_strlen($secret) >= 6) {
                        $message = str_replace($secret, PaymentSettings::mask($secret), $message);
                    }
                }
            }
        }

        // Stripe keys quoted by other parts of a message
        $message = (string) preg_replace('/\b((?:sk|rk|whsec)_(?:(?:test|live)_)?)[A-Za-z0-9]{8,}/', '$1••••', $message);

        return mb_strimwidth($message, 0, 400, '…');
    }

    /**
     * @return array{ok: bool, title: string, details: list<array{0: string, 1: string}>}
     */
    private function testStripe(): array
    {
        if (! $this->stripe->isConfigured()) {
            return ['ok' => false, 'title' => '还没有填写 Stripe 密钥（Secret Key）。', 'details' => []];
        }

        $account = $this->stripe->account();
        $name = $account['settings']['dashboard']['display_name'] ?? $account['business_profile']['name'] ?? $account['email'] ?? null;
        $webhookAt = Cache::get(PaymentSettings::STRIPE_WEBHOOK_KEY);

        return [
            'ok' => true,
            'title' => '连接成功：密钥有效。',
            'details' => [
                ['Stripe 账户', trim(($name ?: '（未设置名称）').' · '.($account['id'] ?? ''), ' ·')],
                ['国家 / 结算币种', strtoupper((string) ($account['country'] ?? '—')).' / '.strtoupper((string) ($account['default_currency'] ?? '—'))],
                ['模式', $this->settings->stripeIsTestMode() ? '测试（不会真实扣款）' : '正式（真实收款）'],
                ['可以收款', ($account['charges_enabled'] ?? true) ? '是' : '否：请在 Stripe 后台完成账户资料审核'],
                ['付款通知签名密钥', $this->settings->value('stripe', 'webhook_secret') ? '已填写' : '未填写：顾客付款后没回到网站时，订单不会自动变成已付款'],
                ['最近收到付款通知', $webhookAt ? Carbon::parse($webhookAt)->timezone(config('app.timezone'))->format('Y-m-d H:i') : '还没有收到（自己电脑上的测试网站收不到；网站上线后在 Stripe 后台发送测试事件确认）'],
            ],
        ];
    }

    /**
     * @return array{ok: bool, title: string, details: list<array{0: string, 1: string}>}
     */
    private function testPayPal(): array
    {
        if (! $this->paypal->isConfigured()) {
            return ['ok' => false, 'title' => '还没有填写 PayPal 客户端 ID（Client ID）和密钥（Secret）。', 'details' => []];
        }

        $token = $this->paypal->requestAccessToken();

        return [
            'ok' => true,
            'title' => '连接成功：Client ID 和 Secret 有效。',
            'details' => [
                ['模式', $this->settings->paypalMode() === 'live' ? '正式（真实收款）' : '沙箱（测试，不会真实扣款）'],
                ['App ID', (string) ($token['app_id'] ?? '—')],
                ['访问令牌有效期', isset($token['expires_in']) ? round(((int) $token['expires_in']) / 3600, 1).' 小时' : '—'],
            ],
        ];
    }

    /**
     * @return array{ok: bool, title: string, details: list<array{0: string, 1: string}>}
     */
    private function testBankTransfer(): array
    {
        $rows = $this->store->bankInfo();
        $options = $this->settings->options('bank_transfer');

        return [
            'ok' => $rows !== [],
            'title' => $rows !== [] ? '银行信息已填写，顾客下单后会看到下面的内容。' : '还没有填写银行信息：请到 店铺设置 → 报价单 →「银行信息」填写。',
            'details' => [
                ['银行信息', $rows === [] ? '未填写' : count($rows).' 行（'.collect($rows)->pluck('label')->implode('、').'）'],
                ['付款期限', $options['days'].' 天，过期自动取消订单并释放库存'],
                ['到期提醒', '截止前 '.$options['remind_hours'].' 小时给还没付款的顾客发提醒邮件'],
                ['付款说明', $options['instructions'] ?: '未填写（可选）'],
            ],
        ];
    }

    /**
     * @return array{ok: bool, title: string, details: list<array{0: string, 1: string}>}
     */
    private function testFake(): array
    {
        $production = app()->isProduction();

        return [
            'ok' => ! $production,
            'title' => $production ? '这是正式网站，不会显示测试支付。' : '测试支付可用：顾客点付款后直接标记为已付款，不会扣款。',
            'details' => [['当前环境', (string) app()->environment()]],
        ];
    }

    /**
     * @return array{ok: bool, title: string, details: list<array{0: string, 1: string}>}
     */
    private function failure(string $code, PaymentException $e): array
    {
        $name = $code === 'paypal' ? 'PayPal' : 'Stripe';
        $previous = $e->getPrevious();
        $status = $previous instanceof RequestException ? $previous->response->status() : null;
        $providerMessage = $previous instanceof RequestException
            ? ($previous->response->json('error.message') ?? $previous->response->json('error_description') ?? $previous->response->json('message'))
            : null;

        $title = match (true) {
            $previous instanceof ConnectionException => "连不上 {$name} 服务器：请检查服务器能否访问外网（防火墙、DNS 或代理）。",
            $status === 401 && $code === 'paypal' => 'PayPal 拒绝了 Client ID 和 Secret：可能复制不完整，或者和模式不匹配（沙箱 App 的密钥只能用沙箱模式，Live App 的只能用正式模式）。',
            $status === 401 => 'Stripe 拒绝了这个 Secret Key：可能复制不完整，或者已经在 Stripe 后台作废。',
            $status === 403 => "{$name} 拒绝访问：受限密钥没有需要的权限，请换成标准 Secret Key 或给受限密钥加上权限。",
            $status !== null => "{$name} 返回错误（HTTP {$status}）。",
            default => "{$name} 请求失败。",
        };

        return [
            'ok' => false,
            'title' => $title,
            'details' => [['错误详情', $this->safeMessage(new PaymentException((string) ($providerMessage ?: $e->getMessage())))]],
        ];
    }

    private function money(int $amount, string $currency): string
    {
        return number_format($amount / 100, 2).' '.strtoupper($currency);
    }
}
