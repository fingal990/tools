<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PageAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_managers_can_create_pages_but_catalog_editors_cannot(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');

        $this->get('/admin/pages/create')->assertOk()->assertSee('adminRichEditor');

        $this->post('/admin/pages', ['title' => 'Size Guide', 'content' => '<p>Measure your chest.</p>', 'is_published' => '1', 'show_in_footer' => '1'])
            ->assertSessionHasNoErrors();

        $page = Page::query()->where('slug', 'size-guide')->sole();
        $this->assertTrue($page->is_published);
        $this->get('/admin/pages')->assertSee('Size Guide')->assertSee('/pages/size-guide');
        $this->get("/admin/pages/{$page->id}/edit")->assertOk()->assertSee('Measure your chest.')->assertSee(route('pages.show', $page), false);

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get('/admin/pages')->assertForbidden();
        $this->post('/admin/pages', ['title' => 'X', 'content' => 'Y'])->assertForbidden();
    }

    public function test_pages_need_an_english_title_and_content_and_a_unique_slug(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        Page::factory()->create(['slug' => 'about-us']);

        $this->post('/admin/pages', ['title_zh' => '关于', 'content_zh' => '<p>你好</p>', 'slug' => 'about-us'])
            ->assertSessionHasErrors(['title', 'content', 'slug']);
    }

    public function test_saving_updates_the_storefront_footer(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $page = Page::factory()->create(['title' => 'Shipping', 'show_in_footer' => true]);
        $this->get('/')->assertSee('Shipping');

        $this->patchJson("/admin/pages/{$page->id}/toggle", ['field' => 'show_in_footer', 'value' => false])->assertOk();
        $this->assertNull(Cache::get(Page::MENU_CACHE_KEY));
        $this->get('/')->assertDontSee('>Shipping<', false);

        $this->put("/admin/pages/{$page->id}", ['title' => 'Delivery', 'content' => '<p>Fast</p><script>alert(1)</script>', 'is_published' => '1', 'show_in_footer' => '1', 'slug' => $page->slug])
            ->assertRedirect("/admin/pages/{$page->id}/edit");
        $this->get(route('pages.show', $page->fresh()))->assertSee('Fast')->assertDontSee('<script>alert', false);
    }

    public function test_the_edit_page_shows_the_publish_status_and_links_to_the_storefront_only_when_published(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $page = Page::factory()->create(['slug' => 'size-guide']);
        $storefrontUrl = route('pages.show', $page);

        $this->get(route('admin.pages.edit', $page))->assertOk()
            ->assertSee('>已发布</span>', false)
            ->assertSee('href="'.$storefrontUrl.'"', false);
        $this->get($storefrontUrl)->assertOk();

        $page->update(['is_published' => false]);

        $this->get(route('admin.pages.edit', $page))->assertOk()
            ->assertSee('>草稿</span>', false)
            ->assertDontSee($storefrontUrl, false);
        $this->get($storefrontUrl)->assertNotFound();
    }

    public function test_with_the_chinese_storefront_content_and_seo_switch_between_english_and_chinese(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $page = Page::factory()->create(['title_zh' => '尺码表', 'content_zh' => '<p>先量胸围。</p>', 'meta_title_zh' => '尺码表说明']);
        $this->enableChineseStorefront();

        $html = $this->get(route('admin.pages.edit', $page))->assertOk()->getContent();

        // 「正文」和「搜索引擎优化」各一组切换，默认打开 English
        $this->assertSame(2, preg_match_all('/<button type="button" aria-pressed="true"[^>]*>English<\/button>\s*<button type="button" aria-pressed="false"[^>]*>中文<\/button>/', $html));
        $this->assertSame(0, preg_match_all('/data-lang-pane="zh"[^>]*\bhidden\b/', $html));
        $this->assertStringContainsString('value="尺码表"', $html);
        $this->assertStringContainsString('先量胸围。', $html);
        $this->assertStringContainsString('value="尺码表说明"', $html);
    }

    public function test_after_a_failed_save_the_card_with_the_chinese_error_opens_chinese(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $page = Page::factory()->create();
        $this->enableChineseStorefront();
        $editUrl = route('admin.pages.edit', $page);

        // 不在这里用 assertSessionHasErrors：调用它以后，下一个页面就读不到闪存的错误了
        $this->from($editUrl)->put(route('admin.pages.update', $page), [
            'title' => $page->title, 'content' => $page->content, 'slug' => $page->slug, 'meta_title_zh' => str_repeat('长', 256),
        ])->assertRedirect($editUrl);

        $html = $this->get($editUrl)->assertOk()->assertSee('不能超过 255 个字符')->getContent();

        // 正文还是 English，搜索引擎优化打开中文
        preg_match_all('/data-lang-tab="(en|zh)"/', $html, $tabs);
        $this->assertSame(['en', 'zh'], $tabs[1]);
    }

    public function test_editor_uploads_go_into_the_file_manager(): void
    {
        Storage::fake('public');
        $admin = Admin::factory()->role(RolePreset::Catalog)->create();
        $this->actingAs($admin, 'admin');

        $this->post('/admin/media/editor-upload', ['file' => UploadedFile::fake()->image('photo.jpg')], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('file.name', 'photo.jpg');

        $file = MediaFile::query()->sole();
        $this->assertSame('Editor uploads', $file->folder->name);
        $this->assertSame($admin->id, $file->uploaded_by);

        $this->post('/admin/media/editor-upload', ['file' => UploadedFile::fake()->create('doc.pdf', 5, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');
        $this->post('/admin/media/editor-upload', ['file' => UploadedFile::fake()->image('x.jpg')], ['Accept' => 'application/json'])->assertForbidden();
    }
}
