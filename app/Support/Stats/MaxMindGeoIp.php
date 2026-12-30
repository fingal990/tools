<?php

namespace App\Support\Stats;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Visitor country from the free MaxMind GeoLite2 Country database, downloaded by
 * `php artisan stats:update-geoip` into storage/app/geoip.
 *
 * The GeoLite2 licence asks for a database at most 30 days behind the latest release. The
 * admin page warns after 35 days without an update, and after 45 days the file is no longer
 * used (countries show as unknown) until an update succeeds.
 */
class MaxMindGeoIp implements GeoIp
{
    public const STALE_DAYS = 35;

    public const EXPIRED_DAYS = 45;

    private ?MaxMindReader $reader = null;

    private bool $opened = false;

    private ?string $error = null;

    public function __construct(private readonly string $file) {}

    public function file(): string
    {
        return $this->file;
    }

    public function country(string $ip): ?string
    {
        $reader = $this->reader();

        if ($reader === null) {
            return null;
        }

        try {
            $record = $reader->get($ip);
        } catch (Throwable $e) {
            $this->reportOnce($e);

            return null;
        }

        $code = is_array($record) ? ($record['country']['iso_code'] ?? $record['registered_country']['iso_code'] ?? null) : null;

        return is_string($code) ? strtoupper($code) : null;
    }

    /**
     * The open database, or null when it is missing, damaged or too old to use.
     */
    public function reader(): ?MaxMindReader
    {
        if (! $this->opened) {
            $this->opened = true;
            $this->error = null;

            if (is_file($this->file)) {
                try {
                    $this->reader = new MaxMindReader($this->file);
                } catch (Throwable $e) {
                    $this->error = $e->getMessage();
                    $this->reportOnce($e);
                }
            }
        }

        if ($this->reader === null || $this->ageInDays($this->reader) > self::EXPIRED_DAYS) {
            return null;
        }

        return $this->reader;
    }

    /**
     * For 工作台 → 访问统计 → 设置. state: missing, broken, ok, stale (warning) or expired (not used).
     *
     * @return array{state: string, built_at: ?CarbonImmutable, age_days: ?int, type: ?string, error: ?string}
     */
    public function status(): array
    {
        $this->reader();

        if ($this->reader === null) {
            return [
                'state' => $this->error !== null ? 'broken' : 'missing',
                'built_at' => null,
                'age_days' => null,
                'type' => null,
                'error' => $this->error,
            ];
        }

        $age = $this->ageInDays($this->reader);

        return [
            'state' => match (true) {
                $age > self::EXPIRED_DAYS => 'expired',
                $age > self::STALE_DAYS => 'stale',
                default => 'ok',
            },
            'built_at' => CarbonImmutable::createFromTimestamp($this->reader->buildEpoch()),
            'age_days' => $age,
            'type' => $this->reader->databaseType(),
            'error' => null,
        ];
    }

    /**
     * Opens the file again on the next lookup (after an update).
     */
    public function forget(): void
    {
        $this->reader = null;
        $this->opened = false;
        $this->error = null;
    }

    private function ageInDays(MaxMindReader $reader): int
    {
        return (int) floor(max(0, now()->getTimestamp() - $reader->buildEpoch()) / 86400);
    }

    /**
     * A damaged file would otherwise be reported on every page view.
     */
    private function reportOnce(Throwable $e): void
    {
        if (Cache::add('stats:geoip-error-reported', true, now()->addHour())) {
            report($e);
        }
    }
}
