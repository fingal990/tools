<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\BlogPost;
use App\Models\Page;
use App\Models\ProjectCase;
use App\Models\SpecTemplate;
use App\Support\Admin\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 每个菜单页和新建页都能打开，顶栏有位置导航，页面标题（h1）只出现一次，页头有一句说明（仪表盘除外）。
 */
class AdminPagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    private const CREATE_PAGES = [
        'customers', 'products', 'categories', 'spec-templates', 'brands', 'coupons', 'banners', 'project-cases',
        'pages', 'blog-posts', 'blog-categories', 'shipping-zones', 'tax-rates', 'admin-accounts', 'roles', 'reply-templates', 'orders',
    ];

    /**
     * @return list<string>
     */
    private function pages(Admin $owner): array
    {
        $menu = collect(app(Navigation::class)->groups($owner))->flatMap(fn ($group) => array_column($group['items'], 'url'));

        return [
            ...$menu->all(),
            ...array_map(fn (string $module) => url("/admin/{$module}/create"), self::CREATE_PAGES),
            route('admin.profile.edit'),
            // 菜单外的页面：游客的往来记录（从询盘、报价单、订单详情页的「全部记录」进来）
            route('admin.customers.lookup', ['email' => 'guest@example.com']),
        ];
    }

    public function test_every_page_has_a_breadcrumb_and_one_page_title(): void
    {
        $owner = Admin::factory()->create();
        $this->actingAs($owner, 'admin');
        $pages = $this->pages($owner);
        $this->assertCount(26 + count(self::CREATE_PAGES) + 2, $pages);

        foreach ($pages as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('aria-label="当前位置"', $html, $url);
            $this->assertSame(1, substr_count($html, '<h1'), "{$url} should have exactly one <h1>");
        }
    }

    public function test_every_page_except_the_dashboard_says_what_it_is_for(): void
    {
        $owner = Admin::factory()->create();
        $this->actingAs($owner, 'admin');

        foreach ($this->pages($owner) as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            if ($url === route('admin.dashboard')) {
                // 仪表盘没有页头，欢迎横幅下面写的是待处理事项
                $this->assertStringNotContainsString('data-page-description', $html);

                continue;
            }

            $this->assertSame(1, preg_match('/<p [^>]*data-page-description[^>]*>\s*\S/u', $html), "{$url} should describe the page in its header (x-admin.page-header description)");
        }
    }

    public function test_the_long_content_forms_open_with_the_chinese_storefront(): void
    {
        $this->enableChineseStorefront();
        $this->actingAs(Admin::factory()->create(), 'admin');

        $urls = [
            ...array_map(fn (string $module) => url("/admin/{$module}/create"), ['pages', 'blog-posts', 'project-cases', 'spec-templates']),
            route('admin.pages.edit', Page::factory()->create()),
            route('admin.blog-posts.edit', BlogPost::factory()->create()),
            route('admin.project-cases.edit', ProjectCase::factory()->create()),
            route('admin.spec-templates.edit', SpecTemplate::factory()->create()),
        ];

        foreach ($urls as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, '<h1'), "{$url} should have exactly one <h1>");
        }
    }

    public function test_the_breadcrumb_links_back_to_the_list(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $html = $this->get('/admin/tax-rates/create')->assertOk()->getContent();
        $trail = substr($html, strpos($html, 'aria-label="当前位置"'), 2000);

        $this->assertStringContainsString('高级设置', $trail);
        $this->assertStringContainsString('href="'.route('admin.tax-rates.index').'"', $trail);
        $this->assertStringContainsString('aria-current="page"', $trail);
    }

    public function test_pages_outside_the_menu_only_show_their_title(): void
    {
        $groups = [['key' => 'x', 'title' => '分组', 'collapsible' => false, 'open' => true, 'items' => [
            ['label' => '税率', 'icon' => 'calculator', 'url' => '/admin/tax-rates', 'active' => false, 'badge' => 0],
        ]]];

        $this->assertSame([['label' => '个人资料与安全', 'url' => null]], Navigation::breadcrumb($groups, '个人资料与安全'));

        $groups[0]['items'][0]['active'] = true;
        $this->assertSame([['label' => '分组', 'url' => null], ['label' => '税率', 'url' => null]], Navigation::breadcrumb($groups, '税率'));
        $this->assertSame('/admin/tax-rates', Navigation::breadcrumb($groups, '编辑税率')[1]['url']);
    }
}
