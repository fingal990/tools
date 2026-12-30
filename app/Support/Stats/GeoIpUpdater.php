<?php

namespace App\Support\Stats;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Downloads the GeoLite2 Country database with the MaxMind account saved in
 * 工作台 → 访问统计 → 设置.
 *
 * A HEAD request (free, not counted against MaxMind's download limit) tells whether a newer
 * release exists; only then is the file downloaded (about 4 MB), checked and swapped in.
 * A failed update keeps the previous file.
 */
class GeoIpUpdater
{
    public const URL = 'https://download.maxmind.com/geoip/databases/GeoLite2-Country/download?suffix=tar.gz';

    private const ARCHIVE_ENTRY = 'GeoLite2-Country.mmdb';

    private const MAX_UNPACKED_BYTES = 209715200;

    public function __construct(
        private readonly StatisticsSettings $settings,
        private readonly MaxMindGeoIp $geoIp,
    ) {}

    /**
     * @return string "updated" or "current"
     *
     * @throws GeoIpUpdateException
     */
    public function update(bool $force = false): string
    {
        $accountId = $this->settings->accountId();
        $licenseKey = $this->settings->licenseKey();

        if ($accountId === null || $licenseKey === null) {
            throw new GeoIpUpdateException('还没有填写 MaxMind 账号 ID 和许可证密钥。');
        }

        $this->settings->put(StatisticsSettings::CHECKED_AT, now()->toIso8601String());

        try {
            $result = $this->run($accountId, $licenseKey, $force);
        } catch (GeoIpUpdateException $e) {
            $this->settings->put(StatisticsSettings::ERROR, $e->getMessage());

            throw $e;
        } catch (ConnectionException $e) {
            $message = '无法连接 MaxMind 下载服务器，请确认服务器可以访问 download.maxmind.com 和 *.r2.cloudflarestorage.com。';
            $this->settings->put(StatisticsSettings::ERROR, $message);

            throw new GeoIpUpdateException($message, previous: $e);
        }

        $this->settings->put(StatisticsSettings::ERROR, null);

        return $result;
    }

    private function run(string $accountId, string $licenseKey, bool $force): string
    {
        $head = $this->http($accountId, $licenseKey)->head(self::URL);
        $this->ensureSuccessful($head);

        $lastModified = $head->header('Last-Modified') ?: null;

        if (! $force && $lastModified !== null
            && $lastModified === $this->settings->get(StatisticsSettings::LAST_MODIFIED)
            && $this->installedFileWorks()) {
            return 'current';
        }

        $target = $this->geoIp->file();
        File::ensureDirectoryExists(dirname($target));

        $archive = dirname($target).'/download-'.Str::random(12).'.tar.gz';
        $unpacked = $target.'.new';

        try {
            $download = $this->http($accountId, $licenseKey)->sink($archive)->get(self::URL);
            $this->ensureSuccessful($download);

            if (file_put_contents($unpacked, $this->extract($archive)) === false) {
                throw new GeoIpUpdateException('无法写入 '.dirname($target).'，请检查 storage 目录的写入权限。');
            }

            $this->validate($unpacked);

            if (! @rename($unpacked, $target)) {
                throw new GeoIpUpdateException('无法替换 '.$target.'，请检查 storage 目录的写入权限。');
            }
        } finally {
            @unlink($archive);
            @unlink($unpacked);
        }

        $this->geoIp->forget();
        $this->settings->put(StatisticsSettings::LAST_MODIFIED, $lastModified ?? ($download->header('Last-Modified') ?: null));
        $this->settings->put(StatisticsSettings::UPDATED_AT, now()->toIso8601String());

        return 'updated';
    }

    private function http(string $accountId, string $licenseKey): PendingRequest
    {
        // Redirects go to Cloudflare R2; Guzzle drops the password when the host changes.
        return Http::withBasicAuth($accountId, $licenseKey)
            ->withUserAgent('LED-Mall-GeoIP-Update/1.0')
            ->connectTimeout(15)
            ->timeout(180);
    }

    private function ensureSuccessful(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        throw new GeoIpUpdateException(match ($response->status()) {
            401 => 'MaxMind 账号 ID 或许可证密钥不正确（HTTP 401）。',
            403 => 'MaxMind 拒绝了下载（HTTP 403）：请确认账号已开通 GeoLite2，许可证密钥仍然有效。',
            429 => 'MaxMind 的下载次数暂时用完了（HTTP 429），稍后会自动再试。',
            default => "MaxMind 下载服务器返回了错误（HTTP {$response->status()}）。",
        });
    }

    /**
     * The .mmdb file from the downloaded .tar.gz (GeoLite2-Country_YYYYMMDD/GeoLite2-Country.mmdb).
     */
    private function extract(string $archive): string
    {
        $compressed = @file_get_contents($archive);
        $tar = is_string($compressed) && $compressed !== '' ? @gzdecode($compressed, self::MAX_UNPACKED_BYTES) : false;

        if (! is_string($tar)) {
            throw new GeoIpUpdateException('下载的文件不是有效的 .tar.gz 压缩包。');
        }

        $offset = 0;
        $length = strlen($tar);

        while ($offset + 512 <= $length) {
            $header = substr($tar, $offset, 512);

            if (trim($header, "\0") === '') {
                break;
            }

            $name = rtrim(substr($header, 0, 100), "\0");
            $prefix = rtrim(substr($header, 345, 155), "\0");

            if (str_starts_with(substr($header, 257, 6), 'ustar') && $prefix !== '') {
                $name = $prefix.'/'.$name;
            }

            $size = (int) octdec(trim(substr($header, 124, 12), "\0 "));
            $type = $header[156];
            $offset += 512;

            if (in_array($type, ['0', "\0"], true) && basename($name) === self::ARCHIVE_ENTRY) {
                if ($offset + $size > $length) {
                    break;
                }

                return substr($tar, $offset, $size);
            }

            $offset += intdiv($size + 511, 512) * 512;
        }

        throw new GeoIpUpdateException('压缩包里没有完整的 GeoLite2-Country.mmdb。');
    }

    private function validate(string $file): void
    {
        try {
            $reader = new MaxMindReader($file);
            $reader->get('8.8.8.8');
        } catch (Throwable $e) {
            throw new GeoIpUpdateException('下载的国家数据库无法读取：'.$e->getMessage(), previous: $e);
        }

        if (! str_contains($reader->databaseType(), 'Country')) {
            throw new GeoIpUpdateException("下载的文件不是国家数据库（{$reader->databaseType()}）。");
        }
    }

    private function installedFileWorks(): bool
    {
        return in_array($this->geoIp->status()['state'], ['ok', 'stale', 'expired'], true);
    }
}
