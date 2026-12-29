<?php

namespace Tests\Feature\Pages;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Page;
use App\Support\PagePresets;
use Database\Seeders\PageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagePresetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_preset_has_english_and_chinese_content(): void
    {
        $this->assertSame(7, PagePresets::create());

        foreach (PagePresets::PAGES as $slug => [$title, $titleZh, $group, $template]) {
            $page = Page::query()->where('slug', $slug)->sole();
            $this->assertSame($title, $page->title);
            $this->assertSame($titleZh, $page->title_zh);
            $this->assertSame($group, $page->footer_group);
            $this->assertSame($template, $page->template);
            $this->assertNotEmpty($page->content, "{$slug} English content");
            $this->assertNotEmpty($page->content_zh, "{$slug} Chinese content");
            $this->assertTrue($page->is_published);
        }

        $this->assertTrue(Page::query()->where('slug', Page::CONTACT)->sole()->isContact());
        $this->assertStringContainsString('[店铺名]', Page::query()->where('slug', Page::ABOUT)->sole()->content_zh);
        $this->assertStringContainsString('[联系邮箱]', Page::query()->where('slug', Page::RETURNS)->sole()->content_zh);
    }

    public function test_presets_never_overwrite_or_duplicate(): void
    {
        Page::factory()->create(['slug' => Page::ABOUT, 'title' => 'Our Story', 'content' => '<p>Mine</p>']);

        $this->assertSame(['contact', 'shipping-policy', 'returns-refunds', 'payment-methods', 'privacy-policy', 'terms-of-service'], array_keys(PagePresets::missing()));
        $this->assertSame(6, PagePresets::create());
        $this->assertSame(0, PagePresets::create());
        $this->assertSame([], PagePresets::missing());

        $about = Page::query()->where('slug', Page::ABOUT)->sole();
        $this->assertSame('Our Story', $about->title);
        $this->assertSame('<p>Mine</p>', $about->content);
        $this->assertSame(7, Page::query()->count());
    }

    public function test_the_admin_button_creates_drafts(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        Page::factory()->create(['slug' => Page::PRIVACY]);

        $this->get('/admin/pages')->assertOk()->assertSee('缺少 6 个常用页面')->assertSee('关于我们、联系我们')->assertSee('一键生成');

        $this->post('/admin/pages/presets')
            ->assertRedirect('/admin/pages')
            ->assertSessionHas('success', '已生成 6 个页面（草稿）。请把方括号里的内容改成你店铺的实际信息，再打开「发布」。');

        $this->assertSame(6, Page::query()->where('is_published', false)->count());
        $this->get('/admin/pages')->assertDontSee('缺少');
        $this->post('/admin/pages/presets')->assertSessionHas('success', '常用页面都已经存在，没有新生成。');
    }

    public function test_the_button_needs_create_permission(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['pages.view', 'pages.update'])->create(), 'admin');

        $this->get('/admin/pages')->assertOk()->assertDontSee('一键生成');
        $this->post('/admin/pages/presets')->assertForbidden();
        $this->assertSame(0, Page::query()->count());
    }

    public function test_the_old_shipping_and_returns_page_is_flagged(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        Page::factory()->create(['slug' => PagePresets::LEGACY_SHIPPING_RETURNS, 'title' => 'Shipping & Returns']);

        $this->get('/admin/pages')->assertDontSee('内容重复');

        $this->seed(PageSeeder::class);
        $this->get('/admin/pages')->assertSee('内容重复');
    }
}
