<?php

namespace Tests\Feature\Content;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\Product;
use App\Models\ProjectCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectCaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_list_filter_detail_and_sitemap(): void
    {
        $product = Product::factory()->create(['name' => 'Outdoor P3.91 Cabinet']);
        $stage = ProjectCase::factory()->featured()->create([
            'title' => 'Festival Main Stage', 'application' => 'Stage & Events', 'meta_keywords' => 'festival led screen',
            'content' => '<p>Built in 3 days.</p><script>alert(1)</script>',
        ]);
        $stage->products()->attach($product, ['sort_order' => 0]);
        ProjectCase::factory()->create(['title' => 'Mall Atrium Wall', 'application' => 'Retail & Shopping Mall']);
        ProjectCase::factory()->inactive()->create(['title' => 'Secret Project']);

        $this->get(route('projects.index'))->assertOk()->assertSee('Festival Main Stage')->assertSee('Mall Atrium Wall')->assertDontSee('Secret Project');
        $this->get(route('projects.index', ['application' => 'Stage & Events']))->assertSee('Festival Main Stage')->assertDontSee('Mall Atrium Wall');

        $this->get(route('projects.show', $stage))
            ->assertOk()
            ->assertSee('<h1', false)
            ->assertSee('Built in 3 days.')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('<meta name="keywords" content="festival led screen">', false)
            ->assertSee('Outdoor P3.91 Cabinet')
            ->assertSee('"@type":"BreadcrumbList"', false);

        $this->get('/projects/secret-project')->assertNotFound();

        $this->get('/')->assertSee('Project cases')->assertSee('Festival Main Stage')->assertDontSee('Mall Atrium Wall');
        $this->get('/')->assertSee(route('projects.index'), false);
        $this->get('/sitemap.xml')->assertSee(route('projects.show', $stage))->assertDontSee('secret-project');
    }

    public function test_admin_creates_a_case_with_gallery_alts_and_products(): void
    {
        Storage::fake(MediaFile::DISK);
        Storage::disk(MediaFile::DISK)->put('projects/a.jpg', 'x');
        Storage::disk(MediaFile::DISK)->put('projects/b.jpg', 'x');
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $product = Product::factory()->create();

        $this->get('/admin/project-cases/create')->assertOk();

        $this->post('/admin/project-cases', [
            'title' => 'Dubai Stadium Ribbon', 'application' => 'Sports & Stadium', 'country' => 'AE', 'year' => '2026',
            'images' => ['projects/a.jpg', 'projects/b.jpg'], 'image_alts' => ['Stadium ribbon screen', ''],
            'product_ids' => [$product->id], 'is_active' => '1', 'is_featured' => '1',
        ])->assertSessionHasNoErrors();

        $case = ProjectCase::query()->sole();
        $this->assertSame('dubai-stadium-ribbon', $case->slug);
        $this->assertSame(['Stadium ribbon screen', null], $case->image_alts);
        $this->assertSame('Stadium ribbon screen', $case->imageAlt(0));
        $this->assertSame('Dubai Stadium Ribbon 2', $case->imageAlt(1));
        $this->assertTrue($case->products->first()->is($product));

        $this->get("/admin/project-cases/{$case->id}/edit")->assertOk()->assertSee('Stadium ribbon screen');
        $this->get('/admin/project-cases')->assertSee('Dubai Stadium Ribbon');

        $this->post('/admin/project-cases', ['title' => '', 'country' => 'ZZ', 'images' => ['../x.jpg']])
            ->assertSessionHasErrors(['title', 'country', 'images.0']);

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get('/admin/project-cases')->assertForbidden();
    }

    public function test_the_edit_page_counts_linked_products_and_links_to_the_storefront_only_when_active(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $case = ProjectCase::factory()->create();
        $case->products()->attach([Product::factory()->create()->id => ['sort_order' => 0], Product::factory()->create()->id => ['sort_order' => 1]]);
        $storefrontUrl = route('projects.show', $case);

        $this->get(route('admin.project-cases.edit', $case))->assertOk()
            ->assertSeeInOrder(['>关联商品</h2>', '>2 个</span>'], false)
            ->assertSee('href="'.$storefrontUrl.'"', false);
        $this->get($storefrontUrl)->assertOk();

        $case->update(['is_active' => false]);

        $this->get(route('admin.project-cases.edit', $case))->assertOk()->assertDontSee($storefrontUrl, false);
        $this->get($storefrontUrl)->assertNotFound();
    }

    public function test_with_the_chinese_storefront_summary_content_and_seo_switch_between_english_and_chinese(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $case = ProjectCase::factory()->create(['title_zh' => '迪拜体育场', 'summary_zh' => '环形屏项目', 'content_zh' => '<p>三天装好。</p>', 'meta_title_zh' => '体育场 LED 屏']);
        $this->enableChineseStorefront();

        $html = $this->get(route('admin.project-cases.edit', $case))->assertOk()->getContent();

        // 「摘要和正文」和「搜索引擎优化」各一组切换，默认打开 English
        $this->assertSame(2, preg_match_all('/<button type="button" aria-pressed="true"[^>]*>English<\/button>\s*<button type="button" aria-pressed="false"[^>]*>中文<\/button>/', $html));
        $this->assertSame(0, preg_match_all('/data-lang-pane="zh"[^>]*\bhidden\b/', $html));
        $this->assertStringContainsString('value="迪拜体育场"', $html);
        $this->assertStringContainsString('环形屏项目', $html);
        $this->assertStringContainsString('三天装好。', $html);
        $this->assertStringContainsString('value="体育场 LED 屏"', $html);
    }

    public function test_after_a_failed_save_the_card_with_the_chinese_error_opens_chinese(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $case = ProjectCase::factory()->create();
        $this->enableChineseStorefront();
        $editUrl = route('admin.project-cases.edit', $case);

        // 不在这里用 assertSessionHasErrors：调用它以后，下一个页面就读不到闪存的错误了
        $this->from($editUrl)->put(route('admin.project-cases.update', $case), ['title' => $case->title, 'summary_zh' => str_repeat('长', 1001)])
            ->assertRedirect($editUrl);

        $html = $this->get($editUrl)->assertOk()->assertSee('不能超过 1000 个字符')->getContent();

        // 摘要和正文打开中文，搜索引擎优化还是 English
        preg_match_all('/data-lang-tab="(en|zh)"/', $html, $tabs);
        $this->assertSame(['zh', 'en'], $tabs[1]);
    }
}
