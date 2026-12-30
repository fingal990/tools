<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Mail\TestMail;
use App\Models\Admin;
use App\Models\CurrencyRate;
use App\Models\MediaFile;
use App\Models\Product;
use App\Support\SiteLayout;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * 店铺设置的标签页：品牌、首页、页脚、SEO 设置在前台的效果，以及测试邮件。
 */
class StoreSettingsTabsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): Admin
    {
        $admin = Admin::factory()->create(['email' => 'owner@shop.example']);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * 只提交一个标签里的字段（low_stock_threshold 是必填项，所有标签共用一个表单）。
     *
     * @param  array<string, mixed>  $fields
     */
    private function save(string $tab, array $fields): TestResponse
    {
        $response = $this->put('/admin/store-settings', ['_tab' => $tab, 'low_stock_threshold' => 5, ...$fields]);

        // 后台请求把语言切成中文；同一个测试里接着请求前台时恢复默认语言（真实请求互不影响）
        app()->setLocale('en');

        return $response;
    }

    public function test_the_settings_page_shows_every_tab(): void
    {
        $this->owner();

        $response = $this->get('/admin/store-settings?tab=footer')->assertOk();

        foreach (['基础资料', '品牌标识', '首页装修', '产品中心首屏', '导航菜单', '页脚设置', 'SEO 优化', '邮件与安全', '在线客服', '报价单'] as $label) {
            $response->assertSee($label);
        }

        $response->assertSee('独立站外观品牌与系统全局配置')
            ->assertSee('统一配置独立站 Logo')
            // 每个标签一张卡片，里面是编号的字段分组
            ->assertSee('页脚栏目与社交媒体')
            ->assertSee('<span class="tabular-nums">3.</span>', false)
            ->assertSee('id="settings-tab-footer"', false)
            ->assertSee('adminSettingsTabs({ tab: \'footer\'', false)
            ->assertSee('编辑导航菜单');
    }

    public function test_unknown_tabs_fall_back_to_the_basic_tab(): void
    {
        $this->owner();

        $this->get('/admin/store-settings?tab=nope')->assertOk()->assertSee('adminSettingsTabs({ tab: \'basic\'', false);

        $this->save('nope', ['store_name' => 'Acme'])->assertRedirect('/admin/store-settings?tab=basic')->assertSessionHasNoErrors();
    }

    public function test_saving_returns_to_the_same_tab_and_keeps_other_settings(): void
    {
        $this->owner();
        app(StoreSettings::class)->save(['phone' => '+1 555 0100']);

        $this->save('footer', ['footer_about' => 'LED screens since 2010.'])
            ->assertRedirect('/admin/store-settings?tab=footer');

        $settings = new StoreSettings;
        $this->assertSame('LED screens since 2010.', $settings->get('footer_about'));
        $this->assertSame('+1 555 0100', $settings->get('phone'));
    }

    public function test_the_tab_with_an_error_opens_first(): void
    {
        $this->owner();

        $this->from('/admin/store-settings?tab=basic')
            ->save('basic', ['social_facebook' => 'javascript:alert(1)'])
            ->assertRedirect('/admin/store-settings?tab=basic')
            ->assertSessionHasErrors('social_facebook');

        $this->followingRedirects()
            ->from('/admin/store-settings?tab=basic')
            ->save('basic', ['social_facebook' => 'javascript:alert(1)'])
            ->assertSee('adminSettingsTabs({ tab: \'footer\'', false)
            ->assertSee('请填写以 https:// 开头的完整网址');
    }

    public function test_brand_and_footer_settings_show_on_the_storefront(): void
    {
        Storage::fake(MediaFile::DISK);
        Storage::disk(MediaFile::DISK)->put('brand/logo.png', UploadedFile::fake()->image('logo.png')->getContent());
        $this->owner();

        $this->save('footer', [
            'site_logo' => 'brand/logo.png',
            'site_tagline' => 'Factory direct LED walls',
            'footer_about' => 'We build LED displays.',
            'footer_title_service' => 'Help center',
            'footer_show_contact' => '0',
            'social_linkedin' => 'https://www.linkedin.com/company/acme',
            'footer_copyright' => 'Copyright {year} {store}',
        ])->assertSessionHasNoErrors();

        app(StoreSettings::class)->save(['contact_email' => 'sales@acme.example']);

        $this->get('/')
            ->assertOk()
            ->assertSee(Storage::disk(MediaFile::DISK)->url('brand/logo.png'), false)
            ->assertSee('Factory direct LED walls')
            ->assertSee('We build LED displays.')
            ->assertSee('href="https://www.linkedin.com/company/acme" target="_blank" rel="noopener" aria-label="LinkedIn"', false)
            ->assertSee('Copyright '.date('Y').' '.config('app.name'))
            ->assertDontSee('mailto:sales@acme.example', false)
            ->assertDontSee('All rights reserved.');
    }

    public function test_social_links_must_be_https_urls(): void
    {
        $this->owner();

        $this->save('footer', ['social_youtube' => 'http://youtube.com/x'])->assertSessionHasErrors('social_youtube');
        $this->save('home', ['home_hero_button_link' => 'javascript:alert(1)'])->assertSessionHasErrors('home_hero_button_link');
        $this->save('home', ['home_hero_button_link' => '//evil.example'])->assertSessionHasErrors('home_hero_button_link');
        $this->save('seo', ['google_site_verification' => '<meta name="x" content="y">'])->assertSessionHasErrors('google_site_verification');
    }

    public function test_header_switches_hide_search_and_currency(): void
    {
        $this->owner();

        CurrencyRate::query()->create(['code' => 'EUR', 'rate' => 0.92, 'rate_date' => now()->toDateString()]);

        $this->get('/')->assertSee('id="site-search"', false)->assertSee('id="currency-switcher"', false);

        $this->save('navigation', ['header_show_search' => '0', 'header_show_currency' => '0'])->assertSessionHasNoErrors();

        $this->get('/')->assertDontSee('id="site-search"', false)->assertDontSee('id="currency-switcher"', false);
    }

    public function test_seo_settings(): void
    {
        $this->owner();

        $this->save('seo', [
            'seo_title_separator' => 'dash',
            'google_site_verification' => 'abc123_XYZ-',
            'bing_site_verification' => 'B1NG',
        ])->assertSessionHasNoErrors();

        $this->get('/blog')
            ->assertOk()
            ->assertSee('<title>Blog - '.config('app.name').'</title>', false)
            ->assertSee('<meta name="google-site-verification" content="abc123_XYZ-">', false)
            ->assertSee('<meta name="msvalidate.01" content="B1NG">', false)
            ->assertDontSee('noindex');

        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /cart')->assertDontSee("Disallow: /\n");

        $this->save('seo', ['seo_noindex' => '1'])->assertSessionHasNoErrors();

        $this->get('/')->assertSee('<meta name="robots" content="noindex, nofollow">', false)->assertDontSee('rel="canonical"', false);
        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get('/robots.txt')->getContent());
    }

    public function test_homepage_banner_cards_and_sections(): void
    {
        $this->owner();
        Product::factory()->create(['name' => 'Rental Panel P3.9']);

        $this->get('/')->assertSee('Explore Catalog')->assertSee('Global Express Shipping')->assertSee('New arrivals');

        $this->save('home', [
            'home_hero_title' => 'Bright LED walls',
            'home_hero_button_text' => 'Browse products',
            'home_hero_button_link' => '/products',
            'home_features' => [
                ['label' => '01 · FACTORY', 'title' => 'Own factory', 'text' => 'Since 2010'],
                ['label' => '', 'title' => '', 'text' => 'hidden card'],
                ['label' => '', 'title' => '', 'text' => ''],
                ['label' => '', 'title' => '', 'text' => ''],
            ],
            'home_sections' => ['', 'featured', 'blog'],
        ])->assertSessionHasNoErrors();

        $this->get('/')
            ->assertOk()
            ->assertSee('Bright LED walls')
            ->assertSee('href="/products"', false)
            ->assertSee('Browse products')
            ->assertSee('Own factory')
            ->assertDontSee('hidden card')
            ->assertDontSee('Global Express Shipping')
            ->assertDontSee('New arrivals')
            ->assertDontSee('Rental Panel P3.9');

        // 全部取消勾选：只提交空值哨兵
        $this->save('home', ['home_sections' => ['']])->assertSessionHasNoErrors();
        $this->assertSame([], app(SiteLayout::class)->homeSections());
    }

    public function test_a_test_email_can_be_sent(): void
    {
        Mail::fake();
        $this->owner();

        $this->post('/admin/store-settings/test-mail', ['test_email' => 'ops@shop.example'])
            ->assertRedirect('/admin/store-settings?tab=mail')
            ->assertSessionHas('success');

        Mail::assertSent(TestMail::class, fn (TestMail $mail) => $mail->hasTo('ops@shop.example'));

        // 不填收件人时发给自己
        $this->post('/admin/store-settings/test-mail', ['test_email' => ''])->assertSessionHas('success');
        Mail::assertSent(TestMail::class, fn (TestMail $mail) => $mail->hasTo('owner@shop.example'));
    }

    public function test_a_failed_test_email_shows_the_reason_without_the_password(): void
    {
        config([
            'mail.default' => 'broken',
            'mail.mailers.broken' => ['transport' => 'broken', 'password' => 'sekret-pass-123'],
        ]);
        Mail::extend('broken', fn () => throw new RuntimeException('535 Authentication failed for user with password sekret-pass-123'));
        $this->owner();

        $this->post('/admin/store-settings/test-mail', ['test_email' => 'ops@shop.example'])
            ->assertRedirect('/admin/store-settings?tab=mail')
            ->assertSessionHas('test_mail_error');

        $this->get('/admin/store-settings?tab=mail')
            ->assertOk()
            ->assertSee('535 Authentication failed')
            ->assertSee('adminSettingsTabs({ tab: \'mail\'', false)
            ->assertDontSee('sekret-pass-123');
    }

    public function test_the_mail_tab_never_shows_the_smtp_password(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.com',
            'mail.mailers.smtp.username' => 'mailer@example.com',
            'mail.mailers.smtp.password' => 'another-secret-987',
        ]);
        $this->owner();

        $this->get('/admin/store-settings?tab=mail')
            ->assertOk()
            ->assertSee('smtp.example.com')
            ->assertSee('已设置（不显示）')
            ->assertDontSee('another-secret-987');
    }

    public function test_viewers_cannot_send_test_emails(): void
    {
        Mail::fake();
        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::SettingsView])->create(), 'admin');

        $this->get('/admin/store-settings')->assertOk()->assertDontSee('发送测试邮件');
        $this->post('/admin/store-settings/test-mail', ['test_email' => 'ops@shop.example'])->assertForbidden();

        Mail::assertNothingSent();
    }
}
