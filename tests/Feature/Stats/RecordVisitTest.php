<?php

namespace Tests\Feature\Stats;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use App\Models\StatEvent;
use App\Models\StatOnlineVisitor;
use App\Support\Stats\GeoIp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RecordVisitTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';

    private const IP = '203.0.113.10';

    public const IP_PUBLIC = '198.51.100.7';

    /**
     * @param  array<string, string>  $headers
     */
    private function visit(string $uri, string $ip = self::IP, ?string $agent = self::BROWSER, array $headers = []): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $agent ?? ''])
            ->withHeaders($headers)
            ->get($uri);
    }

    public function test_a_product_page_view_is_recorded_without_the_ip_address(): void
    {
        $product = Product::factory()->create();

        $response = $this->visit(route('products.show', $product))->assertOk();

        $event = StatEvent::query()->sole();
        $this->assertSame('product_view', $event->type);
        $this->assertSame('product', $event->subject_type);
        $this->assertSame($product->id, $event->subject_id);
        $this->assertSame($product->id, $event->product_id);
        $this->assertSame('/product/'.$product->slug, $event->path);
        $this->assertSame('products.show', $event->route);
        $this->assertTrue($event->is_entry);
        $this->assertSame('direct', $event->source);
        $this->assertSame('desktop', $event->device);
        $this->assertSame('Safari', $event->browser);
        $this->assertSame(32, strlen($event->visitor));
        $this->assertNull($event->country);

        $online = StatOnlineVisitor::query()->sole();
        $this->assertSame($event->visitor, $online->visitor);
        $this->assertSame('/product/'.$product->slug, $online->path);

        // Neither the IP nor the browser string is stored anywhere.
        foreach ([...StatEvent::query()->get()->toArray(), ...StatOnlineVisitor::query()->get()->toArray()] as $row) {
            $this->assertStringNotContainsString(self::IP, json_encode($row));
            $this->assertStringNotContainsString('Macintosh', json_encode($row));
        }

        // No statistics cookie: only the session cookies Laravel sets anyway.
        $names = array_map(fn ($cookie) => $cookie->getName(), $response->headers->getCookies());
        $this->assertEqualsCanonicalizing([config('session.cookie'), 'XSRF-TOKEN'], $names);
    }

    public function test_pages_get_their_own_types(): void
    {
        $category = Category::factory()->create();

        $this->visit('/')->assertOk();
        $this->visit(route('categories.show', $category))->assertOk();
        $this->visit('/products')->assertOk();

        $this->assertSame(
            [['page_view', null, null], ['category_view', 'category', $category->id], ['page_view', null, null]],
            StatEvent::query()->orderBy('id')->get()->map(fn (StatEvent $e) => [$e->type, $e->subject_type, $e->subject_id])->all(),
        );
        $this->assertSame([true, false, false], StatEvent::query()->orderBy('id')->pluck('is_entry')->all());
        $this->assertSame(1, StatOnlineVisitor::query()->count());
    }

    public function test_the_day_is_counted_in_beijing_time(): void
    {
        $this->travelTo(Carbon::parse('2027-01-01 17:00:00', 'UTC'));

        $this->visit('/')->assertOk();

        $event = StatEvent::query()->sole();
        $this->assertSame('2027-01-02', $event->day->toDateString());
        $this->assertSame('2027-01-01 17:00:00', $event->occurred_at->toDateTimeString());

        config(['shop.stats_timezone' => 'Europe/Helsinki']);
        $this->visit('/')->assertOk();
        $this->assertSame('2027-01-01', StatEvent::query()->latest('id')->first()->day->toDateString());
    }

    public function test_the_anonymous_visitor_number_changes_every_day_and_per_device(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10 02:00:00', 'UTC'));

        $this->visit('/');
        $this->visit('/');
        $this->visit('/', '203.0.113.11');
        $this->visit('/', agent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36');

        $this->travelTo(Carbon::parse('2027-03-11 02:00:00', 'UTC'));
        $this->visit('/');

        $visitors = StatEvent::query()->orderBy('id')->pluck('visitor')->all();
        $this->assertSame($visitors[0], $visitors[1]);
        $this->assertCount(4, array_unique($visitors));
    }

    public function test_a_new_visit_starts_after_thirty_minutes_without_activity(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10 02:00:00', 'UTC'));
        $this->visit('/');

        $this->travel(29)->minutes();
        $this->visit('/products');

        $this->travel(31)->minutes();
        $this->visit('/');

        $this->assertSame([true, false, true], StatEvent::query()->orderBy('id')->pluck('is_entry')->all());
    }

    public function test_the_source_is_taken_from_the_first_page_of_a_visit(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10 02:00:00', 'UTC'));

        $this->visit('/', headers: ['Referer' => 'https://www.google.de/']);
        $this->visit('/products', headers: ['Referer' => url('/')]);
        // A link from another website within 30 minutes is a new visit from there.
        $this->visit('/', headers: ['Referer' => 'https://m.facebook.com/groups/led']);
        // Typing the address again is not a new source.
        $this->visit('/products');

        $events = StatEvent::query()->orderBy('id')->get();
        $this->assertSame(['search', 'search', 'social', 'social'], $events->pluck('source')->all());
        $this->assertSame(['Google', 'Google', 'Facebook', 'Facebook'], $events->pluck('source_name')->all());
        $this->assertSame([true, false, true, false], $events->pluck('is_entry')->all());
        $this->assertSame(['google.de', null, 'm.facebook.com', null], $events->pluck('referrer_host')->all());
        $this->assertSame('social', StatOnlineVisitor::query()->sole()->source);
    }

    /**
     * @return iterable<string, array{0: array<string, string>, 1: ?string, 2: string, 3: ?string, 4: ?string}>
     */
    public static function sources(): iterable
    {
        yield 'typed in' => [[], null, 'direct', null, null];
        yield 'Google UK' => [['Referer' => 'https://www.google.co.uk/'], null, 'search', 'Google', null];
        yield 'Bing' => [['Referer' => 'https://www.bing.com/search?q=led'], null, 'search', 'Bing', null];
        yield 'Baidu' => [['Referer' => 'https://www.baidu.com/link?url=x'], null, 'search', 'Baidu', null];
        yield 'DuckDuckGo' => [['Referer' => 'https://duckduckgo.com/'], null, 'search', 'DuckDuckGo', null];
        yield 'Yandex' => [['Referer' => 'https://yandex.ru/search/'], null, 'search', 'Yandex', null];
        yield 'LinkedIn short link' => [['Referer' => 'https://lnkd.in/abc'], null, 'social', 'LinkedIn', null];
        yield 'YouTube' => [['Referer' => 'https://www.youtube.com/'], null, 'social', 'YouTube', null];
        yield 'X' => [['Referer' => 'https://t.co/xyz'], null, 'social', 'X (Twitter)', null];
        yield 'WhatsApp' => [['Referer' => 'https://web.whatsapp.com/'], null, 'social', 'WhatsApp', null];
        yield 'another website' => [['Referer' => 'https://www.ledforum.example/thread/1'], null, 'referral', 'ledforum.example', null];
        yield 'campaign link' => [[], '?utm_source=Newsletter&utm_medium=email&utm_campaign=Spring-2027', 'campaign', 'newsletter', 'spring-2027'];
        yield 'campaign without name' => [['Referer' => 'https://www.google.com/'], '?utm_source=google-ads', 'campaign', 'google-ads', 'google-ads'];
        yield 'app referrer' => [['Referer' => 'android-app://com.google.android.gm/'], null, 'direct', null, null];
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('sources')]
    public function test_traffic_sources_are_recognised(array $headers, ?string $query, string $source, ?string $name, ?string $campaign): void
    {
        $this->visit('/'.($query ?? ''), headers: $headers)->assertOk();

        $event = StatEvent::query()->sole();
        $this->assertSame($source, $event->source);
        $this->assertSame($name, $event->source_name);
        $this->assertSame($campaign, $event->campaign);
        $this->assertSame('/', $event->path);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function devices(): iterable
    {
        yield 'iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.2 Mobile/15E148 Safari/604.1', 'mobile', 'Safari'];
        yield 'iPad' => ['Mozilla/5.0 (iPad; CPU OS 17_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.2 Mobile/15E148 Safari/604.1', 'tablet', 'Safari'];
        yield 'Android phone' => ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36', 'mobile', 'Chrome'];
        yield 'Android tablet' => ['Mozilla/5.0 (Linux; Android 13; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36', 'tablet', 'Chrome'];
        yield 'Samsung' => ['Mozilla/5.0 (Linux; Android 14; SM-S921B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0 Mobile Safari/537.36', 'mobile', 'Samsung'];
        yield 'WeChat' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 MicroMessenger/8.0.47 NetType/WIFI Language/zh_CN', 'mobile', 'WeChat'];
        yield 'Edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 Edg/131.0', 'desktop', 'Edge'];
        yield 'Firefox' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0', 'desktop', 'Firefox'];
        yield 'Opera' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 OPR/116.0', 'desktop', 'Opera'];
        yield 'Yandex Browser' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 YaBrowser/24.12 Safari/537.36', 'desktop', 'Chrome'];
    }

    #[DataProvider('devices')]
    public function test_devices_and_browsers_are_recognised(string $agent, string $device, string $browser): void
    {
        $this->visit('/', agent: $agent)->assertOk();

        $event = StatEvent::query()->sole();
        $this->assertSame($device, $event->device);
        $this->assertSame($browser, $event->browser);
    }

    /**
     * @return iterable<string, array{0: ?string, 1?: array<string, string>}>
     */
    public static function ignoredVisitors(): iterable
    {
        yield 'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'];
        yield 'Baiduspider' => ['Mozilla/5.0 (compatible; Baiduspider/2.0; +http://www.baidu.com/search/spider.html)'];
        yield 'link preview' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'];
        yield 'uptime monitor' => ['Mozilla/5.0 (compatible; UptimeRobot/2.0; http://www.uptimerobot.com/)'];
        yield 'headless browser' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0 Safari/537.36'];
        yield 'script' => ['python-requests/2.32.3'];
        yield 'empty' => [null];
        yield 'prefetch' => [self::BROWSER, ['Sec-Purpose' => 'prefetch']];
        yield 'old prefetch' => [self::BROWSER, ['Purpose' => 'prefetch']];
        yield 'Firefox prefetch' => [self::BROWSER, ['X-Moz' => 'prefetch']];
        yield 'Safari preview' => [self::BROWSER, ['X-Purpose' => 'preview']];
        yield 'ajax' => [self::BROWSER, ['X-Requested-With' => 'XMLHttpRequest']];
        yield 'json' => [self::BROWSER, ['Accept' => 'application/json']];
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('ignoredVisitors')]
    public function test_robots_prefetches_and_background_requests_are_not_counted(?string $agent, array $headers = []): void
    {
        $this->visit('/', agent: $agent, headers: $headers);

        $this->assertSame(0, StatEvent::query()->count());
        $this->assertSame(0, StatOnlineVisitor::query()->count());
    }

    public function test_messaging_apps_are_counted(): void
    {
        // In-app browsers of messaging apps are people, not link previews.
        $this->visit('/', agent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 WhatsApp/2.24 Telegram-iOS')->assertOk();

        $this->assertSame(1, StatEvent::query()->count());
    }

    public function test_signed_in_admins_are_not_counted(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Owner)->create(), 'admin');

        $this->visit('/')->assertOk();

        $this->assertSame(0, StatEvent::query()->count());
    }

    public function test_only_successful_storefront_pages_are_counted(): void
    {
        $this->visit('/product/does-not-exist')->assertNotFound();
        $this->visit(route('products.show', Product::factory()->inactive()->create()))->assertNotFound();
        $this->visit('/sitemap.xml')->assertOk();
        $this->visit('/robots.txt')->assertOk();
        $this->visit('/admin/login');
        $this->visit('/up');
        $this->withServerVariables(['REMOTE_ADDR' => self::IP, 'HTTP_USER_AGENT' => self::BROWSER])->post('/currency', ['currency' => 'EUR']);
        $this->withServerVariables(['REMOTE_ADDR' => self::IP, 'HTTP_USER_AGENT' => self::BROWSER])->head('/');

        $this->assertSame(0, StatEvent::query()->count());
    }

    public function test_a_broken_statistics_database_never_breaks_the_page(): void
    {
        Exceptions::fake();
        $this->app->instance(GeoIp::class, new class implements GeoIp
        {
            public function country(string $ip): ?string
            {
                throw new RuntimeException('Country database is damaged');
            }
        });

        $this->visit('/')->assertOk();

        $this->assertSame(0, StatEvent::query()->count());
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Country database is damaged');
    }

    public function test_the_country_comes_from_the_country_database(): void
    {
        $this->app->instance(GeoIp::class, new class implements GeoIp
        {
            public function country(string $ip): ?string
            {
                return $ip === RecordVisitTest::IP_PUBLIC ? 'FI' : 'XX1';
            }
        });

        $this->visit('/', self::IP_PUBLIC)->assertOk();
        $this->visit('/', '198.51.100.20')->assertOk();

        // Anything that is not a two-letter code is treated as unknown.
        $this->assertSame(['FI', null], StatEvent::query()->orderBy('id')->pluck('country')->all());
        $this->assertSame(['FI'], StatOnlineVisitor::query()->whereNotNull('country')->pluck('country')->all());
    }
}
