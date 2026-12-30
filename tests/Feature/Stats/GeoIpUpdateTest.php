<?php

namespace Tests\Feature\Stats;

use App\Models\Setting;
use App\Support\Stats\GeoIp;
use App\Support\Stats\GeoIpUpdater;
use App\Support\Stats\MaxMindGeoIp;
use App\Support\Stats\StatisticsSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Phar;
use PharData;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MmdbWriter;
use Tests\TestCase;

class GeoIpUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const LAST_MODIFIED = 'Tue, 05 Jan 2027 15:04:12 GMT';

    private string $dir;

    private MaxMindGeoIp $geoIp;

    /**
     * @var array{archive: string, headHeaders: array<string, string>, status: int}
     */
    private array $maxMind;

    private bool $faked = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/geoip-test-'.Str::random(10);
        $this->geoIp = new MaxMindGeoIp($this->dir.'/GeoLite2-Country.mmdb');
        $this->app->instance(MaxMindGeoIp::class, $this->geoIp);
        $this->app->instance(GeoIp::class, $this->geoIp);

        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    private function saveAccount(): void
    {
        app(StatisticsSettings::class)->saveCredentials('123456', 'abcDEF_0123456789_mmk');
    }

    private function database(string $code = 'FI', string $type = 'GeoLite2-Country'): string
    {
        return (new MmdbWriter(databaseType: $type))->add('193.166.0.0/15', MmdbWriter::country($code, 'Test country'))->build();
    }

    /**
     * A .tar.gz laid out like MaxMind's download.
     *
     * @param  array<string, string>|null  $files
     */
    private function archive(?array $files = null): string
    {
        $tar = sys_get_temp_dir().'/geolite-'.Str::random(10).'.tar';
        $phar = new PharData($tar);

        foreach ($files ?? ['GeoLite2-Country_20270105/COPYRIGHT.txt' => 'Database and Contents Copyright (c) 2027 MaxMind, Inc.', 'GeoLite2-Country_20270105/GeoLite2-Country.mmdb' => $this->database()] as $name => $contents) {
            $phar->addFromString($name, $contents);
        }

        $phar->compress(Phar::GZ);
        unset($phar);
        $bytes = (string) file_get_contents($tar.'.gz');
        @unlink($tar);
        @unlink($tar.'.gz');

        return $bytes;
    }

    /**
     * @param  array<string, string>  $headHeaders
     */
    private function fakeMaxMind(string $archive, array $headHeaders = ['Last-Modified' => self::LAST_MODIFIED], int $status = 200): void
    {
        // Http::fake() keeps earlier stubs, so later calls change what this one answers.
        $this->maxMind = compact('archive', 'headHeaders', 'status');

        if ($this->faked) {
            return;
        }

        $this->faked = true;

        Http::fake(function (Request $request) {
            if (! str_starts_with($request->url(), GeoIpUpdater::URL)) {
                return null;
            }

            ['archive' => $archive, 'headHeaders' => $headHeaders, 'status' => $status] = $this->maxMind;

            if ($status !== 200) {
                return Http::response('', $status);
            }

            return $request->method() === 'HEAD'
                ? Http::response('', 200, $headHeaders)
                : Http::response($archive, 200, ['Content-Type' => 'application/gzip', 'Last-Modified' => $headHeaders['Last-Modified'] ?? self::LAST_MODIFIED]);
        });
    }

    public function test_the_database_is_downloaded_and_used_for_visitor_countries(): void
    {
        $this->saveAccount();
        $this->fakeMaxMind($this->archive());

        $this->artisan('stats:update-geoip')->expectsOutput('Country database updated.')->assertSuccessful();

        $this->assertFileExists($this->dir.'/GeoLite2-Country.mmdb');
        $this->assertSame(['GeoLite2-Country.mmdb'], array_map('basename', File::files($this->dir)), 'No downloads or temporary files are left behind.');
        $this->assertSame('FI', $this->geoIp->country('193.166.3.1'));

        Http::assertSent(fn (Request $request) => $request->method() === 'HEAD'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('123456:abcDEF_0123456789_mmk')));
        Http::assertSentCount(2);

        $settings = app(StatisticsSettings::class);
        $this->assertSame(self::LAST_MODIFIED, $settings->get(StatisticsSettings::LAST_MODIFIED));
        $this->assertNotNull($settings->time(StatisticsSettings::UPDATED_AT));
        $this->assertNotNull($settings->time(StatisticsSettings::CHECKED_AT));
        $this->assertNull($settings->get(StatisticsSettings::ERROR));

        // A visit now gets its country.
        $this->withServerVariables(['REMOTE_ADDR' => '193.166.3.1', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0 Safari/537.36'])
            ->get('/')->assertOk();
        $this->assertDatabaseHas('stat_events', ['country' => 'FI']);
    }

    public function test_an_unchanged_release_is_not_downloaded_again(): void
    {
        $this->saveAccount();
        $this->fakeMaxMind($this->archive());
        $this->artisan('stats:update-geoip')->assertSuccessful();

        $this->artisan('stats:update-geoip')->expectsOutput('Country database is already the latest release.')->assertSuccessful();
        Http::assertSentCount(3);

        $this->artisan('stats:update-geoip --force')->expectsOutput('Country database updated.')->assertSuccessful();
        Http::assertSentCount(5);

        // A newer release is downloaded.
        $this->fakeMaxMind($this->archive(), ['Last-Modified' => 'Fri, 08 Jan 2027 15:00:00 GMT']);
        $this->artisan('stats:update-geoip')->expectsOutput('Country database updated.')->assertSuccessful();
        $this->assertSame('Fri, 08 Jan 2027 15:00:00 GMT', app(StatisticsSettings::class)->get(StatisticsSettings::LAST_MODIFIED));
    }

    public function test_without_an_account_nothing_is_requested(): void
    {
        $this->artisan('stats:update-geoip')->expectsOutputToContain('No MaxMind account saved')->assertSuccessful();

        Http::assertNothingSent();
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function refusals(): iterable
    {
        yield 'wrong key' => [401, 'MaxMind 账号 ID 或许可证密钥不正确（HTTP 401）。'];
        yield 'no GeoLite2 access' => [403, 'MaxMind 拒绝了下载（HTTP 403）'];
        yield 'download limit' => [429, 'HTTP 429'];
        yield 'server error' => [503, 'MaxMind 下载服务器返回了错误（HTTP 503）。'];
    }

    #[DataProvider('refusals')]
    public function test_refused_downloads_keep_the_old_file_and_show_the_reason(int $status, string $message): void
    {
        File::ensureDirectoryExists($this->dir);
        file_put_contents($this->dir.'/GeoLite2-Country.mmdb', $this->database('SE'));
        $this->saveAccount();
        $this->fakeMaxMind('', status: $status);

        $this->artisan('stats:update-geoip')->expectsOutputToContain($message)->assertFailed();

        $this->assertSame('SE', $this->geoIp->country('193.166.3.1'));
        $this->assertStringContainsString($message, (string) app(StatisticsSettings::class)->get(StatisticsSettings::ERROR));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function badDownloads(): iterable
    {
        yield 'not gzip' => ['plain', '下载的文件不是有效的 .tar.gz 压缩包。'];
        yield 'no database in the archive' => ['no-mmdb', '压缩包里没有完整的 GeoLite2-Country.mmdb。'];
        yield 'damaged database' => ['damaged', '下载的国家数据库无法读取'];
        yield 'another database' => ['asn', '下载的文件不是国家数据库（GeoLite2-ASN）。'];
    }

    #[DataProvider('badDownloads')]
    public function test_bad_downloads_are_rejected(string $case, string $message): void
    {
        File::ensureDirectoryExists($this->dir);
        file_put_contents($this->dir.'/GeoLite2-Country.mmdb', $this->database('SE'));
        $this->saveAccount();

        $archive = match ($case) {
            'plain' => 'this is not an archive',
            'no-mmdb' => $this->archive(['GeoLite2-Country_20270105/README.txt' => 'nothing here']),
            'damaged' => $this->archive(['GeoLite2-Country_20270105/GeoLite2-Country.mmdb' => 'garbage']),
            'asn' => $this->archive(['GeoLite2-ASN_20270105/GeoLite2-Country.mmdb' => $this->database(type: 'GeoLite2-ASN')]),
        };
        $this->fakeMaxMind($archive);

        $this->expectExceptionMessage($message);

        try {
            app(GeoIpUpdater::class)->update();
        } finally {
            $this->assertSame('SE', $this->geoIp->country('193.166.3.1'), 'The previous file stays in place.');
            $this->assertSame(['GeoLite2-Country.mmdb'], array_map('basename', File::files($this->dir)));
            $this->assertSame($message, mb_substr((string) app(StatisticsSettings::class)->get(StatisticsSettings::ERROR), 0, mb_strlen($message)));
        }
    }

    public function test_the_licence_key_is_stored_encrypted(): void
    {
        $this->saveAccount();

        $stored = Setting::query()->whereKey(StatisticsSettings::LICENSE_KEY)->value('value');
        $this->assertStringNotContainsString('abcDEF_0123456789_mmk', (string) $stored);
        $this->assertSame('abcDEF_0123456789_mmk', app(StatisticsSettings::class)->licenseKey());
        $this->assertSame('abcD••••_mmk', app(StatisticsSettings::class)->maskedLicenseKey());

        // A key encrypted with another APP_KEY is treated as not saved.
        Setting::query()->whereKey(StatisticsSettings::LICENSE_KEY)->update(['value' => 'eyJpdiI6ImJyb2tlbiJ9']);
        $this->assertNull(app(StatisticsSettings::class)->licenseKey());
        $this->assertTrue(app(StatisticsSettings::class)->licenseKeyUnreadable());
        $this->assertFalse(app(StatisticsSettings::class)->hasCredentials());
    }

    public function test_the_update_is_scheduled_every_day(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'stats:update-geoip'));

        $this->assertNotNull($event);
        $this->assertSame('30 3 * * *', $event->expression);
        $this->assertSame('Asia/Shanghai', $event->timezone);
    }
}
