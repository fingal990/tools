<?php

namespace Tests\Feature\Pages;

use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class StorefrontPageMenusTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_footer_has_columns(): void
    {
        Page::factory()->create(['title' => 'Shipping Policy', 'footer_group' => 'service', 'sort_order' => 2]);
        Page::factory()->create(['title' => 'Contact Us', 'footer_group' => 'service', 'sort_order' => 1]);
        Page::factory()->create(['title' => 'Privacy Policy', 'footer_group' => 'legal']);
        Page::factory()->create(['title' => 'Hidden From Footer', 'footer_group' => 'legal', 'show_in_footer' => false]);
        Page::factory()->draft()->create(['title' => 'Draft Page', 'footer_group' => 'service']);

        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Customer service', 'Contact Us', 'Shipping Policy', 'Legal', 'Privacy Policy'])
            // 「关于我们」栏没有页面，不显示
            ->assertDontSee('>Company<', false)
            ->assertDontSee('Hidden From Footer')
            ->assertDontSee('Draft Page');

        $this->enableChineseStorefront()->withSession(['locale' => 'zh_CN'])->get('/')->assertSee('客户服务')->assertSee('政策条款');
    }

    public function test_header_links(): void
    {
        $about = Page::factory()->create(['title' => 'About Us', 'title_zh' => '关于我们', 'show_in_header' => true, 'show_in_footer' => false]);
        Page::factory()->create(['title' => 'Footer Only Page']);
        Page::factory()->draft()->create(['title' => 'Draft Header Page', 'show_in_header' => true]);

        $response = $this->get('/')->assertOk();
        $response->assertSee('href="'.route('pages.show', $about).'"', false)->assertDontSee('Draft Header Page');
        $this->assertSame(1, substr_count($response->getContent(), 'Footer Only Page'));

        $this->get(route('pages.show', $about))->assertSee('aria-current="page"', false);
        $this->enableChineseStorefront()->withSession(['locale' => 'zh_CN'])->get('/')->assertSee('关于我们');
    }

    public function test_saving_a_page_refreshes_the_menus(): void
    {
        $page = Page::factory()->create(['title' => 'Old Title']);
        $this->get('/')->assertSee('Old Title');
        $this->assertNotNull(Cache::get(Page::MENU_CACHE_KEY));

        $page->update(['title' => 'New Title']);
        $this->assertNull(Cache::get(Page::MENU_CACHE_KEY));
        $this->get('/')->assertSee('New Title')->assertDontSee('Old Title');

        $page->delete();
        $this->get('/')->assertDontSee('New Title');
    }
}
