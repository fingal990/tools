<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\Admin\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 每个菜单页和新建页都能打开，顶栏有位置导航，页面标题（h1）只出现一次。
 */
class AdminPagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    private const CREATE_PAGES = [
        'customers', 'products', 'categories', 'spec-templates', 'brands', 'coupons', 'banners', 'project-cases',
        'pages', 'blog-posts', 'blog-categories', 'shipping-zones', 'tax-rates', 'admin-accounts', 'roles',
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
        ];
    }

    public function test_every_page_has_a_breadcrumb_and_one_page_title(): void
    {
        $owner = Admin::factory()->create();
        $this->actingAs($owner, 'admin');
        $pages = $this->pages($owner);
        $this->assertCount(25 + count(self::CREATE_PAGES) + 1, $pages);

        foreach ($pages as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('aria-label="当前位置"', $html, $url);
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
