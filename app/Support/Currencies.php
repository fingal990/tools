<?php

namespace App\Support;

use App\Models\CurrencyRate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Number;

/**
 * Reference prices in other currencies. Customers always pay in the store
 * currency (USD); converted prices are shown next to it, marked "≈".
 */
class Currencies
{
    public const COOKIE = 'currency';

    public const CACHE_KEY = 'currency-rates';

    /**
     * Currencies with a daily European Central Bank reference rate that
     * matter for the store's markets: code => name.
     */
    public const SUPPORTED = [
        'EUR' => 'Euro',
        'GBP' => 'British pound',
        'JPY' => 'Japanese yen',
        'KRW' => 'South Korean won',
        'SGD' => 'Singapore dollar',
        'THB' => 'Thai baht',
        'MYR' => 'Malaysian ringgit',
        'PHP' => 'Philippine peso',
        'IDR' => 'Indonesian rupiah',
        'AUD' => 'Australian dollar',
        'CAD' => 'Canadian dollar',
        'CHF' => 'Swiss franc',
        'HKD' => 'Hong Kong dollar',
        'NZD' => 'New Zealand dollar',
        'SEK' => 'Swedish krona',
        'DKK' => 'Danish krone',
        'PLN' => 'Polish złoty',
    ];

    private const API = 'https://api.frankfurter.dev/v1/latest';

    private ?string $selected = null;

    public function __construct(private readonly StoreSettings $settings) {}

    /**
     * Currencies customers can pick: enabled in Store settings and with a rate.
     *
     * @return array<string, string> code => name
     */
    public function available(): array
    {
        $enabled = array_filter(array_map('trim', explode(',', (string) $this->settings->get('display_currencies'))));

        return array_intersect_key(self::SUPPORTED, array_flip($enabled), $this->rates());
    }

    /**
     * The customer's chosen display currency, or null for the store currency.
     */
    public function selected(): ?string
    {
        if ($this->selected !== null) {
            return $this->selected === '' ? null : $this->selected;
        }

        $code = strtoupper((string) request()->cookie(self::COOKIE));
        $this->selected = array_key_exists($code, $this->available()) ? $code : '';

        return $this->selected === '' ? null : $this->selected;
    }

    public function choose(?string $code): void
    {
        $code = strtoupper((string) $code);

        if (array_key_exists($code, $this->available())) {
            Cookie::queue(self::COOKIE, $code, 60 * 24 * 365);
            $this->selected = $code;
        } else {
            Cookie::queue(Cookie::forget(self::COOKIE));
            $this->selected = '';
        }
    }

    /**
     * "≈ €18.40" for an amount in store-currency cents, or null when the
     * customer sees the store currency.
     */
    public function approximate(int $cents, ?string $code = null): ?string
    {
        $code ??= $this->selected();
        $rate = $code ? ($this->rates()[$code] ?? null) : null;

        if ($rate === null) {
            return null;
        }

        return '≈ '.Number::currency($cents / 100 * $rate, in: $code, locale: 'en');
    }

    /**
     * Downloads today's rates. Existing rates are kept when the request fails.
     *
     * @return int number of rates stored
     */
    public function refresh(): int
    {
        $response = Http::timeout(20)->acceptJson()->get(self::API, [
            'base' => config('shop.currency'),
            'symbols' => implode(',', array_keys(self::SUPPORTED)),
        ])->throw()->json();

        $stored = 0;

        foreach ($response['rates'] ?? [] as $code => $rate) {
            if (array_key_exists($code, self::SUPPORTED) && is_numeric($rate) && $rate > 0) {
                CurrencyRate::query()->updateOrCreate(['code' => $code], ['rate' => $rate, 'rate_date' => $response['date']]);
                $stored++;
            }
        }

        Cache::forget(self::CACHE_KEY);

        return $stored;
    }

    /**
     * @return array<string, float> code => rate
     */
    private function rates(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHours(6), fn () => CurrencyRate::query()->pluck('rate', 'code')->map(fn ($rate) => (float) $rate)->all());
    }
}
