<?php

namespace App\Payments;

use App\Models\Admin;
use App\Models\PaymentMethod;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use PDOException;

/**
 * Payment method settings from 设置 → 支付方式, with .env as the fallback.
 *
 * Credentials saved in the admin are encrypted with APP_KEY (PaymentMethod::credentials) and
 * win over the .env values; apply() writes the effective values into config('payments.*'),
 * which is what the gateways read. Only the encrypted rows are cached, never plain keys.
 * A method without a saved row works exactly as before the admin page existed.
 */
class PaymentSettings
{
    public const CACHE_KEY = 'payment-methods';

    /**
     * Last time a correctly signed Stripe webhook arrived (ISO 8601).
     */
    public const STRIPE_WEBHOOK_KEY = 'payments.stripe.last_webhook_at';

    public const CODES = ['stripe', 'paypal', 'bank_transfer', 'fake'];

    /**
     * Secret fields per method: field => config key.
     */
    public const CREDENTIALS = [
        'stripe' => [
            'secret_key' => 'payments.stripe.secret_key',
            'webhook_secret' => 'payments.stripe.webhook_secret',
        ],
        'paypal' => [
            'client_id' => 'payments.paypal.client_id',
            'client_secret' => 'payments.paypal.client_secret',
        ],
    ];

    public const PAYPAL_MODES = ['sandbox' => '沙箱（测试）', 'live' => '正式（真实收款）'];

    /**
     * Bank transfer: default days to pay, and the allowed range.
     */
    public const BANK_TRANSFER_DAYS = 7;

    public const BANK_TRANSFER_MAX_DAYS = 60;

    /**
     * Bank transfer: hours before the deadline when the customer gets a payment reminder.
     */
    public const BANK_TRANSFER_REMIND_HOURS = 24;

    /**
     * @var array<string, array<string, mixed>>|null raw rows by code (credentials still encrypted)
     */
    private ?array $rows = null;

    /**
     * @var array<string, PaymentMethod>
     */
    private array $models = [];

    /**
     * @var array<string, mixed>|null config values from .env, captured before the first override
     */
    private ?array $envDefaults = null;

    /**
     * @var array<string, true> config keys currently overridden by saved settings
     */
    private array $overridden = [];

    /**
     * Writes the saved credentials and PayPal mode into config('payments.*').
     */
    public function apply(): void
    {
        $this->envDefaults ??= $this->readEnvDefaults();

        foreach (self::CREDENTIALS as $code => $fields) {
            $saved = $this->savedCredentials($code);

            foreach ($fields as $field => $key) {
                $this->override($key, filled($saved[$field] ?? null) ? (string) $saved[$field] : null);
            }
        }

        $mode = $this->model('paypal')?->mode;
        $this->override('payments.paypal.mode', array_key_exists((string) $mode, self::PAYPAL_MODES) ? $mode : null);
    }

    /**
     * Shown at checkout (when also configured). Without a saved row: Stripe and PayPal follow .env
     * as before, the test payment follows PAYMENT_FAKE_ENABLED, bank transfer is off.
     */
    public function isEnabled(string $code): bool
    {
        $model = $this->model($code);

        if ($model !== null) {
            return (bool) $model->is_enabled;
        }

        return match ($code) {
            'fake' => (bool) config('payments.fake'),
            'bank_transfer' => false,
            default => true,
        };
    }

    public function hasRow(string $code): bool
    {
        return $this->model($code) !== null;
    }

    /**
     * Effective value of a secret field (saved or .env).
     */
    public function value(string $code, string $field): ?string
    {
        $key = self::CREDENTIALS[$code][$field] ?? null;

        return $key && filled(config($key)) ? (string) config($key) : null;
    }

    /**
     * The .env value of a secret field (used again when the saved one is cleared).
     */
    public function envValue(string $code, string $field): ?string
    {
        $this->envDefaults ??= $this->readEnvDefaults();
        $key = self::CREDENTIALS[$code][$field] ?? null;

        if ($key === null) {
            return null;
        }

        $value = isset($this->overridden[$key]) ? ($this->envDefaults[$key] ?? null) : config($key);

        return filled($value) ? (string) $value : null;
    }

    /**
     * Where a secret field comes from: "database" (后台填写), "env" or null (not set).
     */
    public function source(string $code, string $field): ?string
    {
        if (filled($this->savedCredentials($code)[$field] ?? null)) {
            return 'database';
        }

        return $this->value($code, $field) !== null ? 'env' : null;
    }

    /**
     * The value for display: prefix, dots and the last four characters.
     */
    public function masked(string $code, string $field): ?string
    {
        $value = $this->value($code, $field);

        return $value === null ? null : self::mask($value);
    }

    public static function mask(string $value): string
    {
        if (mb_strlen($value) <= 10) {
            return '••••'.mb_substr($value, -2);
        }

        $prefix = preg_match('/^((?:sk|rk|pk|whsec)_(?:(?:test|live)_)?)/', $value, $m) ? $m[1] : mb_substr($value, 0, 4);

        return $prefix.'••••'.mb_substr($value, -4);
    }

    public function paypalMode(): string
    {
        return config('payments.paypal.mode') === 'live' ? 'live' : 'sandbox';
    }

    /**
     * Stripe test keys (sk_test_ / rk_test_) take no real money.
     */
    public function stripeIsTestMode(): bool
    {
        return (bool) preg_match('/^(sk|rk)_test_/', (string) $this->value('stripe', 'secret_key'));
    }

    /**
     * Saved options merged over the defaults.
     *
     * @return array<string, mixed>
     */
    public function options(string $code): array
    {
        $saved = (array) ($this->model($code)?->options ?? []);

        if ($code === 'bank_transfer') {
            $days = max(1, min(self::BANK_TRANSFER_MAX_DAYS, (int) ($saved['days'] ?? self::BANK_TRANSFER_DAYS)));

            return [
                'days' => $days,
                'instructions' => filled($saved['instructions'] ?? null) ? (string) $saved['instructions'] : null,
                // The reminder always comes before the deadline (also for rows saved before it existed).
                'remind_hours' => max(1, min($days * 24 - 1, (int) ($saved['remind_hours'] ?? self::BANK_TRANSFER_REMIND_HOURS))),
            ];
        }

        return $saved;
    }

    /**
     * Saved credentials could not be decrypted (APP_KEY changed): they count as not set.
     */
    public function decryptFailed(string $code): bool
    {
        $model = $this->model($code);

        if ($model === null || $model->getRawOriginal('credentials') === null) {
            return false;
        }

        try {
            $model->credentials;

            return false;
        } catch (DecryptException) {
            return true;
        }
    }

    public function updatedBy(string $code): ?string
    {
        return $this->model($code)?->editor?->name;
    }

    public function updatedAt(string $code): ?CarbonInterface
    {
        return $this->model($code)?->updated_at;
    }

    /**
     * Saves one method. Blank credentials keep the saved value; fields listed in $clear go back to .env.
     *
     * @param  array{is_enabled?: bool, mode?: string|null, credentials?: array<string, string|null>, clear?: list<string>, options?: array<string, mixed>}  $data
     */
    public function save(string $code, array $data, ?Admin $admin = null): void
    {
        $method = PaymentMethod::query()->firstOrNew(['code' => $code]);

        $credentials = $this->savedCredentials($code);

        foreach ($data['credentials'] ?? [] as $field => $value) {
            if (isset(self::CREDENTIALS[$code][$field]) && filled($value)) {
                $credentials[$field] = trim((string) $value);
            }
        }

        foreach ($data['clear'] ?? [] as $field) {
            unset($credentials[$field]);
        }

        $method->forceFill([
            'is_enabled' => (bool) ($data['is_enabled'] ?? $this->isEnabled($code)),
            'mode' => array_key_exists('mode', $data) ? $data['mode'] : $method->mode,
            'credentials' => $credentials === [] ? null : $credentials,
            'options' => array_key_exists('options', $data) ? $data['options'] : $method->options,
            'updated_by' => $admin?->id,
        ])->save();

        $this->flush();
        $this->apply();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->rows = null;
        $this->models = [];
    }

    /**
     * Saved (decrypted) credentials, or [] when there are none or they cannot be decrypted.
     *
     * @return array<string, mixed>
     */
    private function savedCredentials(string $code): array
    {
        $model = $this->model($code);

        if ($model === null || $model->getRawOriginal('credentials') === null) {
            return [];
        }

        try {
            return (array) $model->credentials;
        } catch (DecryptException) {
            return [];
        }
    }

    private function model(string $code): ?PaymentMethod
    {
        if (array_key_exists($code, $this->models)) {
            return $this->models[$code];
        }

        $row = $this->rows()[$code] ?? null;

        return $this->models[$code] = $row === null ? null : (new PaymentMethod)->newFromBuilder($row);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        try {
            return $this->rows = Cache::rememberForever(self::CACHE_KEY, fn () => PaymentMethod::query()
                ->toBase()
                ->get()
                ->mapWithKeys(fn (object $row) => [$row->code => (array) $row])
                ->all());
        } catch (QueryException|PDOException) {
            // Not migrated yet: behave as before the payment settings existed.
            return $this->rows = [];
        }
    }

    private function override(string $key, ?string $value): void
    {
        if ($value !== null) {
            config([$key => $value]);
            $this->overridden[$key] = true;
        } elseif (isset($this->overridden[$key])) {
            config([$key => $this->envDefaults[$key] ?? null]);
            unset($this->overridden[$key]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readEnvDefaults(): array
    {
        $keys = ['payments.paypal.mode'];

        foreach (self::CREDENTIALS as $fields) {
            array_push($keys, ...array_values($fields));
        }

        return collect($keys)->mapWithKeys(fn (string $key) => [$key => config($key)])->all();
    }
}
