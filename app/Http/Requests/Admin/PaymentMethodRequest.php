<?php

namespace App\Http\Requests\Admin;

use App\Models\PaymentMethod;
use App\Payments\PaymentSettings;
use App\Support\StoreSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * 保存一种支付方式（设置 → 支付方式）。字段在 {code}[...] 下，例如 stripe[secret_key]，
 * 这样同一页面上其他支付方式的表单不会带上这次的旧值和错误。
 * 密钥留空表示不修改；修改或清除密钥要输入自己的后台密码。
 */
class PaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('update', PaymentMethod::class);
    }

    public function code(): string
    {
        return (string) $this->route('code');
    }

    /**
     * 出错时回到这种支付方式的卡片。
     */
    protected function getRedirectUrl(): string
    {
        return route('admin.payments.index').'#payment-'.$this->code();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $code = $this->code();
        $p = fn (string $field) => "{$code}.{$field}";
        $fields = array_keys(PaymentSettings::CREDENTIALS[$code] ?? []);

        $rules = [
            $code => ['nullable', 'array'],
            $p('is_enabled') => ['nullable', 'boolean'],
        ];

        if ($fields !== []) {
            $rules[$p('clear')] = ['nullable', 'array'];
            $rules[$p('clear').'.*'] = [Rule::in($fields)];
            $rules[$p('current_password')] = [Rule::requiredIf(fn () => $this->changesCredentials()), 'nullable', 'current_password:admin'];
        }

        return $rules + match ($code) {
            'stripe' => [
                $p('secret_key') => ['nullable', 'string', 'max:255', 'regex:/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/'],
                $p('webhook_secret') => ['nullable', 'string', 'max:255', 'regex:/^whsec_[A-Za-z0-9]+$/'],
            ],
            'paypal' => [
                $p('client_id') => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-]{10,255}$/'],
                $p('client_secret') => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-]{10,255}$/'],
                $p('mode') => ['required', Rule::in(array_keys(PaymentSettings::PAYPAL_MODES))],
            ],
            'bank_transfer' => [
                $p('days') => ['required', 'integer', 'min:1', 'max:'.PaymentSettings::BANK_TRANSFER_MAX_DAYS],
                $p('remind_hours') => ['nullable', 'integer', 'min:1', 'max:'.(PaymentSettings::BANK_TRANSFER_MAX_DAYS * 24 - 1)],
                $p('instructions') => ['nullable', 'string', 'max:1000'],
            ],
            default => [],
        };
    }

    /**
     * 打开开关时，保存后的配置必须齐全。
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->code() === 'bank_transfer' && filled($this->input('bank_transfer.remind_hours'))) {
                $hours = (int) $this->input('bank_transfer.days') * 24;

                if ((int) $this->input('bank_transfer.remind_hours') >= $hours) {
                    $validator->errors()->add('bank_transfer.remind_hours', '到期提醒要早于付款期限：付款期限是 '.$this->input('bank_transfer.days')." 天（{$hours} 小时），请填 1 到 ".($hours - 1).' 之间的小时数。');
                }
            }

            if ($validator->errors()->isNotEmpty() || ! $this->boolean($this->code().'.is_enabled')) {
                return;
            }

            $key = $this->code().'.is_enabled';

            switch ($this->code()) {
                case 'stripe':
                    if ($this->effective('secret_key') === null) {
                        $validator->errors()->add($key, '请先填写 Stripe 密钥（Secret Key），才能在结账页显示 Stripe。');
                    }
                    break;
                case 'paypal':
                    if ($this->effective('client_id') === null || $this->effective('client_secret') === null) {
                        $validator->errors()->add($key, '请先填写 PayPal 客户端 ID（Client ID）和密钥（Secret），才能在结账页显示 PayPal。');
                    }
                    break;
                case 'bank_transfer':
                    if (app(StoreSettings::class)->bankInfo() === []) {
                        $validator->errors()->add($key, '请先在 店铺设置 → 报价单 填写银行信息，顾客下单后才知道往哪里转账。');
                    }
                    break;
                case 'fake':
                    if (app()->isProduction()) {
                        $validator->errors()->add($key, '这是正式网站，不能开启测试支付。');
                    }
                    break;
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stripe.secret_key.regex' => '密钥（Secret Key）以 sk_test_、sk_live_（或受限密钥 rk_）开头，请在 Stripe 后台 → 开发者 → API 密钥 复制完整的值。',
            'stripe.webhook_secret.regex' => '付款通知签名密钥以 whsec_ 开头，在 Stripe 后台 → 开发者 → Webhooks → 你的端点 → 签名密钥 里复制。',
            'paypal.client_id.regex' => '客户端 ID（Client ID）只包含字母、数字、下划线和减号，请从 PayPal Developer → Apps & Credentials 复制。',
            'paypal.client_secret.regex' => '密钥（Secret）只包含字母、数字、下划线和减号，请从 PayPal Developer → Apps & Credentials 复制。',
            '*.current_password.required' => '修改或清除密钥前，请输入你的后台登录密码确认。',
            '*.current_password.current_password' => '后台密码不正确。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'stripe.secret_key' => '密钥（Secret Key）',
            'stripe.webhook_secret' => '付款通知签名密钥',
            'paypal.client_id' => '客户端 ID（Client ID）',
            'paypal.client_secret' => '密钥（Secret）',
            'paypal.mode' => '模式',
            'bank_transfer.days' => '付款期限',
            'bank_transfer.remind_hours' => '到期提醒',
            'bank_transfer.instructions' => '付款说明',
            '*.current_password' => '后台密码',
        ];
    }

    /**
     * Data for PaymentSettings::save().
     *
     * @return array<string, mixed>
     */
    public function settingsData(): array
    {
        $code = $this->code();
        $data = ['is_enabled' => $this->boolean("{$code}.is_enabled")];

        if (isset(PaymentSettings::CREDENTIALS[$code])) {
            $data['credentials'] = collect(PaymentSettings::CREDENTIALS[$code])
                ->keys()
                ->mapWithKeys(fn (string $field) => [$field => $this->input("{$code}.{$field}")])
                ->all();
            $data['clear'] = array_values((array) $this->input("{$code}.clear", []));
        }

        if ($code === 'paypal') {
            $data['mode'] = $this->input('paypal.mode');
        }

        if ($code === 'bank_transfer') {
            $data['options'] = [
                'days' => (int) $this->input('bank_transfer.days'),
                'remind_hours' => filled($this->input('bank_transfer.remind_hours')) ? (int) $this->input('bank_transfer.remind_hours') : PaymentSettings::BANK_TRANSFER_REMIND_HOURS,
                'instructions' => filled($this->input('bank_transfer.instructions')) ? trim((string) $this->input('bank_transfer.instructions')) : null,
            ];
        }

        return $data;
    }

    /**
     * A key is typed in, or a saved key is cleared.
     */
    public function changesCredentials(): bool
    {
        $code = $this->code();

        foreach (array_keys(PaymentSettings::CREDENTIALS[$code] ?? []) as $field) {
            if (filled($this->input("{$code}.{$field}"))) {
                return true;
            }
        }

        return array_filter((array) $this->input("{$code}.clear", [])) !== [];
    }

    /**
     * The value a field will have after saving: typed in, back to .env when cleared, or unchanged.
     */
    private function effective(string $field): ?string
    {
        $code = $this->code();
        $settings = app(PaymentSettings::class);

        if (filled($typed = $this->input("{$code}.{$field}"))) {
            return trim((string) $typed);
        }

        if (in_array($field, (array) $this->input("{$code}.clear", []), true)) {
            return $settings->envValue($code, $field);
        }

        return $settings->value($code, $field);
    }
}
