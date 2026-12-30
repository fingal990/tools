<?php

namespace App\Support\Stats;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Settings of 工作台 → 访问统计: the MaxMind account for the country database (the licence key
 * is encrypted with APP_KEY) and the result of the last database update.
 *
 * Read straight from the settings table, never cached: only the admin page and the update
 * command need them.
 */
class StatisticsSettings
{
    public const ACCOUNT_ID = 'stats_maxmind_account_id';

    public const LICENSE_KEY = 'stats_maxmind_license_key';

    /**
     * Last-Modified of the downloaded file, as sent by MaxMind.
     */
    public const LAST_MODIFIED = 'stats_geoip_last_modified';

    public const CHECKED_AT = 'stats_geoip_checked_at';

    public const UPDATED_AT = 'stats_geoip_updated_at';

    public const ERROR = 'stats_geoip_error';

    public function accountId(): ?string
    {
        return $this->get(self::ACCOUNT_ID);
    }

    public function licenseKey(): ?string
    {
        $encrypted = $this->get(self::LICENSE_KEY);

        if ($encrypted === null) {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            // APP_KEY changed: the key has to be entered again.
            return null;
        }
    }

    public function hasCredentials(): bool
    {
        return $this->accountId() !== null && $this->licenseKey() !== null;
    }

    /**
     * A licence key was saved but can no longer be decrypted (APP_KEY changed).
     */
    public function licenseKeyUnreadable(): bool
    {
        return $this->get(self::LICENSE_KEY) !== null && $this->licenseKey() === null;
    }

    public function maskedLicenseKey(): ?string
    {
        $key = $this->licenseKey();

        if ($key === null) {
            return null;
        }

        return mb_strlen($key) <= 8 ? '••••'.mb_substr($key, -2) : mb_substr($key, 0, 4).'••••'.mb_substr($key, -4);
    }

    /**
     * @param  ?string  $licenseKey  null keeps the saved key
     */
    public function saveCredentials(?string $accountId, ?string $licenseKey): void
    {
        $this->put(self::ACCOUNT_ID, $accountId);

        if ($licenseKey !== null) {
            $this->put(self::LICENSE_KEY, Crypt::encryptString($licenseKey));
        }
    }

    public function clearCredentials(): void
    {
        $this->put(self::ACCOUNT_ID, null);
        $this->put(self::LICENSE_KEY, null);
    }

    public function time(string $key): ?CarbonImmutable
    {
        $value = $this->get($key);

        try {
            return $value !== null ? CarbonImmutable::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function get(string $key): ?string
    {
        $value = Setting::query()->whereKey($key)->value('value');

        return filled($value) ? (string) $value : null;
    }

    public function put(string $key, ?string $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => filled($value) ? $value : null]);
    }
}
