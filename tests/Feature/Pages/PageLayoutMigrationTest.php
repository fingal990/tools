<?php

namespace Tests\Feature\Pages;

use App\Models\Page;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 已有页面升级后按网址别名归入页脚分栏，联系页用联系我们模板。
 */
class PageLayoutMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_07_000000_add_layout_columns_to_pages_table.php';

    public function test_existing_pages_are_sorted_into_footer_columns(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $now = now();
        foreach (['privacy-policy', 'terms-of-service', 'shipping-returns', 'contact', 'our-story'] as $slug) {
            DB::table('pages')->insert(['title' => $slug, 'slug' => $slug, 'content' => '<p>x</p>', 'created_at' => $now, 'updated_at' => $now]);
        }

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $group = fn (string $slug) => Page::query()->where('slug', $slug)->value('footer_group');
        $this->assertSame('legal', $group('privacy-policy'));
        $this->assertSame('legal', $group('terms-of-service'));
        $this->assertSame('service', $group('shipping-returns'));
        $this->assertSame('service', $group('contact'));
        $this->assertSame('company', $group('our-story'));

        $this->assertSame('contact', Page::query()->where('slug', 'contact')->value('template'));
        $this->assertSame('default', Page::query()->where('slug', 'our-story')->value('template'));
        $this->assertFalse((bool) Page::query()->where('slug', 'our-story')->value('show_in_header'));
    }

    public function test_new_pages_get_defaults(): void
    {
        $page = Page::factory()->create();

        $this->assertSame('service', $page->footer_group);
        $this->assertSame('客户服务', $page->footerGroupLabel());
        $this->assertFalse($page->show_in_header);
        $this->assertFalse($page->isContact());
        $this->assertTrue(Page::factory()->contact()->create()->isContact());
    }
}
