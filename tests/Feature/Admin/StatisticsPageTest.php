<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\BlogPost;
use App\Models\Product;
use App\Models\Quote;
use App\Models\StatEvent;
use App\Models\StatOnlineVisitor;
use App\Support\Stats\GeoIp;
use App\Support\Stats\GeoIpUpdater;
use App\Support\Stats\MaxMindGeoIp;
use App\Support\Stats\StatisticsSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Phar;
use PharData;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MmdbWriter;
use Tests\TestCase;

class StatisticsPageTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private BlogPost $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-03-10 02:00:00', 'UTC'));
        $this->product = Product::factory()->create(['name' => 'P3.91 Rental Cabinet', 'name_zh' => 'P3.91 租赁箱体']);
        $this->post = BlogPost::factory()->create(['title' => 'How to choose a pixel pitch']);
        $this->seedEvents();
    }

    private function seedEvents(): void
    {
        $base = ['occurred_at' => '2027-03-10 01:00:00', 'day' => '2027-03-10', 'is_entry' => false, 'path' => '/', 'source' => 'direct', 'device' => 'desktop', 'browser' => 'Chrome'];
        $visitor = fn (string $v) => str_pad($v, 32, '0');
        $rows = [
            ['visitor' => $visitor('a'), 'type' => 'page_view', 'is_entry' => true, 'source' => 'search', 'source_name' => 'Google', 'country' => 'DE'],
            ['visitor' => $visitor('a'), 'type' => 'product_view', 'subject_type' => 'product', 'subject_id' => $this->product->id, 'product_id' => $this->product->id, 'path' => '/product/'.$this->product->slug, 'source' => 'search', 'source_name' => 'Google', 'country' => 'DE'],
            ['visitor' => $visitor('b'), 'type' => 'product_view', 'is_entry' => true, 'subject_type' => 'product', 'subject_id' => 999, 'product_id' => 999, 'path' => '/product/gone', 'country' => 'US', 'device' => 'mobile', 'browser' => 'Safari'],
            ['visitor' => $visitor('b'), 'type' => 'post_view', 'subject_type' => 'post', 'subject_id' => $this->post->id, 'path' => '/blog/'.$this->post->slug, 'country' => 'US', 'device' => 'mobile', 'browser' => 'Safari'],
            ['visitor' => $visitor('b'), 'type' => 'search', 'path' => '/search', 'term' => 'holographic fan', 'results' => 0, 'country' => 'US', 'device' => 'mobile', 'browser' => 'Safari'],
            ['visitor' => $visitor('a'), 'type' => 'quote_open', 'path' => '/quote', 'product_id' => $this->product->id, 'source' => 'search', 'source_name' => 'Google', 'country' => 'DE'],
            ['visitor' => $visitor('a'), 'type' => 'quote_calculate', 'path' => '/quote/calculate', 'product_id' => $this->product->id, 'source' => 'search', 'source_name' => 'Google', 'country' => 'DE'],
            ['visitor' => $visitor('a'), 'type' => 'quote_create', 'path' => '/quote', 'product_id' => $this->product->id, 'subject_type' => 'quote', 'subject_id' => 1, 'source' => 'search', 'source_name' => 'Google', 'country' => 'DE'],
            ['visitor' => $visitor('a'), 'type' => 'quote_pdf', 'path' => '/quotes/{quote}/pdf', 'product_id' => $this->product->id, 'subject_type' => 'quote', 'subject_id' => 1, 'source' => 'search', 'source_name' => 'Google', 'country' => 'DE'],
        ];

        $columns = ['subject_type' => null, 'subject_id' => null, 'product_id' => null, 'source_name' => null, 'country' => null, 'term' => null, 'results' => null];
        StatEvent::query()->insert(array_map(fn (array $row) => [...$base, ...$columns, ...$row], $rows));

        StatOnlineVisitor::query()->insert(['visitor' => $visitor('a'), 'last_seen_at' => now()->subMinute()->toDateTimeString(), 'path' => '/quote', 'country' => 'DE', 'device' => 'desktop', 'source' => 'search', 'source_name' => 'Google']);
    }

    private function asRole(RolePreset $role): Admin
    {
        $admin = Admin::factory()->role($role)->create();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * @param  list<string>  $permissions
     */
    private function asPermissions(array $permissions): void
    {
        $this->actingAs(Admin::factory()->withPermissions($permissions)->create(), 'admin');
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function tabs(): iterable
    {
        yield 'overview' => ['overview', ['访客与浏览量', '在线报价使用情况', 'P3.91 租赁箱体', '搜索引擎', 'Germany']];
        yield 'visitors' => ['visitors', ['现在在线', '/quote', 'Google（搜索引擎）', 'United States', '手机', 'Safari', '着陆页']];
        yield 'products' => ['products', ['P3.91 租赁箱体', '已删除（ID 999）', 'holographic fan', '没有结果的搜索词']];
        yield 'content' => ['content', ['How to choose a pixel pitch', '按博客分类', '这段时间发布的文章']];
        yield 'quotes' => ['quotes', ['报价漏斗', '打开报价页', '计算过报价', '按箱体', 'P3.91 租赁箱体']];
        yield 'pdf' => ['pdf', ['下载趋势', '最近 50 次下载', 'Germany', 'P3.91 租赁箱体']];
        yield 'settings' => ['settings', ['MaxMind 账号', '还没有下载', 'This product includes GeoLite Data created by MaxMind']];
    }

    /**
     * @param  list<string>  $texts
     */
    #[DataProvider('tabs')]
    public function test_every_tab_shows_its_numbers(string $tab, array $texts): void
    {
        $this->asRole(RolePreset::Owner);

        $response = $this->get('/admin/statistics?tab='.$tab)->assertOk();

        foreach ($texts as $text) {
            $response->assertSee($text);
        }
    }

    public function test_periods_can_be_chosen(): void
    {
        $this->asRole(RolePreset::Owner);

        $this->get('/admin/statistics?period=30d')->assertOk()->assertSee('2027年2月9日 – 3月10日')->assertSee('按天');
        $this->get('/admin/statistics?period=custom&from=2026-01-01&to=2027-03-10')->assertOk()->assertSee('按月');
        $this->get('/admin/statistics?period=custom&from=2026-12-01&to=2027-03-10')->assertOk()->assertSee('按周');
        $this->get('/admin/statistics?period=yesterday')->assertOk()->assertSee('2027年3月9日');
        $this->get('/admin/statistics?tab=nope')->assertOk()->assertSee('访客与浏览量');
    }

    public function test_the_overview_cards_and_the_dashboard_show_todays_numbers(): void
    {
        $this->asRole(RolePreset::Manager);

        $this->get('/admin/statistics?period=today')->assertOk()
            ->assertSeeInOrder(['访客', '2', '访问次数', '2', '浏览量', '6'])
            ->assertSee('在线访客');

        $this->get('/admin')->assertOk()
            ->assertSeeInOrder(['在线访客', '1', '今天的访客', '2', '今天生成的报价单', '1', '今天的 PDF 下载', '1'])
            ->assertSee(route('admin.statistics.index', ['tab' => 'pdf', 'period' => 'today']));
    }

    public function test_who_can_see_what(): void
    {
        // Manager: statistics and export, no settings tab
        $this->asRole(RolePreset::Manager);
        $this->get('/admin/statistics')->assertOk()->assertSee('导出 CSV')->assertDontSee('?tab=settings', false);
        $this->get('/admin/statistics?tab=settings')->assertOk()->assertSee('访客与浏览量');
        $this->put('/admin/statistics/settings', ['maxmind_account_id' => '1'])->assertForbidden();
        $this->post('/admin/statistics/geoip-update')->assertForbidden();

        // View only: no export
        $this->asPermissions(['statistics.view']);
        $this->get('/admin/statistics')->assertOk()->assertDontSee('导出 CSV');
        $this->get('/admin/statistics/export')->assertForbidden();
        $this->getJson('/admin/statistics/online')->assertOk();

        // Settings viewers see the tab read-only
        $this->asPermissions(['statistics.view', 'settings.view']);
        $this->get('/admin/statistics?tab=settings')->assertOk()->assertSee('只读')->assertDontSee('保存并下载数据库');

        $this->asRole(RolePreset::Catalog);
        $this->get('/admin/statistics')->assertForbidden();
        $this->getJson('/admin/statistics/online')->assertForbidden();
        $this->get('/admin')->assertDontSee('访问统计');
    }

    public function test_online_visitors_as_json(): void
    {
        $this->asRole(RolePreset::Manager);

        $this->getJson('/admin/statistics/online')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('visitors.0.path', '/quote')
            ->assertJsonPath('visitors.0.country', 'Germany')
            ->assertJsonPath('visitors.0.source', '搜索引擎 · Google');
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function exports(): iterable
    {
        yield 'overview' => ['overview', ['开始日期,结束日期,', '2027-03-10,2027-03-10,2,2,6,2,1,1,1,1,1,0']];
        yield 'visitors' => ['visitors', ['访问来源,搜索引擎,1,1', '国家/地区,Germany,3,1', '设备,手机,3,1']];
        yield 'products' => ['products', ['商品,"P3.91 租赁箱体",1,1,1,1,1,0,0', '没有结果的搜索词,"holographic fan",1,1']];
        yield 'content' => ['content', ['文章,"How to choose a pixel pitch",1,1']];
        yield 'quotes' => ['quotes', ['报价步骤,打开报价页,1,1,100', '箱体,"P3.91 租赁箱体",1,1,1,1,0']];
        yield 'pdf' => ['pdf', ['按箱体,"P3.91 租赁箱体",1,1', '按国家/地区,Germany,1,1']];
    }

    /**
     * @param  list<string>  $lines
     */
    #[DataProvider('exports')]
    public function test_each_tab_exports_a_csv(string $tab, array $lines): void
    {
        $this->asRole(RolePreset::Manager);

        $response = $this->get("/admin/statistics/export?tab={$tab}&period=today")->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("statistics-{$tab}-2027-03-10-2027-03-10.csv", (string) $response->headers->get('Content-Disposition'));

        foreach ($lines as $line) {
            $this->assertStringContainsString($line, $csv);
        }
    }

    public function test_formula_like_search_terms_are_escaped_in_the_csv(): void
    {
        StatEvent::query()->insert(['occurred_at' => '2027-03-10 01:00:00', 'day' => '2027-03-10', 'visitor' => str_repeat('c', 32), 'type' => 'search', 'path' => '/search', 'term' => '=hyperlink("x")', 'results' => 0, 'source' => 'direct', 'device' => 'desktop', 'browser' => 'Chrome']);
        $this->asRole(RolePreset::Owner);

        $csv = $this->get('/admin/statistics/export?tab=products&period=today')->streamedContent();

        $this->assertStringContainsString("'=hyperlink", $csv);
    }

    public function test_the_owner_saves_the_maxmind_account_and_the_database_is_downloaded(): void
    {
        $dir = sys_get_temp_dir().'/geoip-page-'.Str::random(8);
        $geoIp = new MaxMindGeoIp($dir.'/GeoLite2-Country.mmdb');
        $this->app->instance(MaxMindGeoIp::class, $geoIp);
        $this->app->instance(GeoIp::class, $geoIp);

        $tar = sys_get_temp_dir().'/geolite-page-'.Str::random(8).'.tar';
        $phar = new PharData($tar);
        $phar->addFromString('GeoLite2-Country_20270309/GeoLite2-Country.mmdb', (new MmdbWriter)->add('81.2.69.0/24', MmdbWriter::country('GB', 'United Kingdom'))->build());
        $phar->compress(Phar::GZ);
        unset($phar);
        $archive = (string) file_get_contents($tar.'.gz');
        @unlink($tar);
        @unlink($tar.'.gz');

        Http::preventStrayRequests();
        Http::fake(fn (HttpRequest $request) => str_starts_with($request->url(), GeoIpUpdater::URL)
            ? ($request->method() === 'HEAD' ? Http::response('', 200, ['Last-Modified' => 'Tue, 09 Mar 2027 10:00:00 GMT']) : Http::response($archive))
            : null);

        $this->asRole(RolePreset::Owner);

        $this->put('/admin/statistics/settings', ['maxmind_account_id' => 'abc', 'maxmind_license_key' => 'bad key!'])
            ->assertSessionHasErrors(['maxmind_account_id', 'maxmind_license_key']);

        $this->put('/admin/statistics/settings', ['maxmind_account_id' => '123456', 'maxmind_license_key' => 'abcDEF_0123456789_mmk'])
            ->assertRedirect('/admin/statistics?tab=settings')
            ->assertSessionHas('success', 'MaxMind 账号已保存，国家数据库已下载。以后每天自动检查更新。');

        $this->assertSame('GB', $geoIp->country('81.2.69.10'));
        $this->get('/admin/statistics?tab=settings')->assertOk()->assertSee('正常使用')->assertSee('abcD••••_mmk')->assertDontSee('abcDEF_0123456789_mmk');

        // Saving again without a key keeps the saved one.
        $this->put('/admin/statistics/settings', ['maxmind_account_id' => '123456', 'maxmind_license_key' => ''])->assertSessionHas('success', 'MaxMind 账号没有变化。');
        $this->assertSame('abcDEF_0123456789_mmk', app(StatisticsSettings::class)->licenseKey());

        $this->post('/admin/statistics/geoip-update')->assertSessionHas('success', '国家数据库已经是最新版本，不需要下载。');

        $this->put('/admin/statistics/settings', ['clear' => '1'])->assertSessionHas('success');
        $this->assertFalse(app(StatisticsSettings::class)->hasCredentials());
        $this->post('/admin/statistics/geoip-update')->assertSessionHas('error', '下载国家数据库失败：还没有填写 MaxMind 账号 ID 和许可证密钥。');

        File::deleteDirectory($dir);
    }

    public function test_the_country_database_warning_is_shown(): void
    {
        $this->asRole(RolePreset::Manager);

        $this->get('/admin/statistics')->assertOk()
            ->assertSee('还没有国家数据库')
            ->assertSee('请超级管理员在「访问统计 → 设置」里处理。');
    }

    public function test_an_empty_site_explains_that_admins_are_not_counted(): void
    {
        StatEvent::query()->delete();
        $this->asRole(RolePreset::Owner);

        $this->get('/admin/statistics')->assertOk()->assertSee('还没有访问数据')->assertSee('已登录的管理员浏览前台不计入');
    }

    public function test_quote_numbers_link_to_the_quotation_for_those_who_may_see_it(): void
    {
        $quote = Quote::query()->forceCreate(['id' => 1, 'token' => Str::random(40), 'number' => 'Q-20270310-0001', 'product_id' => $this->product->id, 'status' => 'generated', 'summary' => [], 'items' => [], 'total' => 372000, 'currency' => 'USD']);

        $this->asRole(RolePreset::Owner);
        $this->get('/admin/statistics?tab=pdf')->assertOk()->assertSee('Q-20270310-0001')->assertSee(route('admin.quotes.show', $quote), false);

        $this->asPermissions(['statistics.view']);
        $this->get('/admin/statistics?tab=pdf')->assertOk()->assertSee('Q-20270310-0001')->assertDontSee(route('admin.quotes.show', $quote), false);
    }
}
