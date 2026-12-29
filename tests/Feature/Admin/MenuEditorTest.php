<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Page;
use App\Support\MainMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 内容管理 → 导航菜单：编辑、校验、权限和恢复默认。
 */
class MenuEditorTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function item(int $depth, array $overrides = []): array
    {
        return ['depth' => $depth, 'type' => 'link', 'label' => 'Item', 'url' => '/x', 'open_new_tab' => 0, 'auto_children' => 0, 'is_active' => 1, ...$overrides];
    }

    public function test_managers_can_open_and_save_the_menu(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $category = Category::factory()->create(['name' => 'Rental']);
        $page = Page::factory()->create(['title' => 'Support']);

        $this->get('/admin/menu')->assertOk()->assertSee('adminMenuEditor', false)->assertSee('保存菜单')->assertSee('撤销修改')->assertSee('前台效果预览');

        $this->put('/admin/menu', ['items' => [
            $this->item(0, ['type' => 'route', 'route_key' => 'products', 'label' => '']),
            $this->item(1, ['type' => 'category', 'target_id' => $category->id, 'label' => '', 'auto_children' => 1]),
            $this->item(2, ['label' => 'Rental FAQ', 'url' => '/pages/rental-faq']),
            $this->item(1, ['type' => 'page', 'target_id' => $page->id, 'label' => 'Help']),
            $this->item(0, ['label' => 'Catalog', 'url' => 'https://cdn.example.com/catalog.pdf', 'open_new_tab' => 1]),
            $this->item(0, ['type' => 'group', 'route_key' => 'header_pages', 'label' => 'ignored']),
        ]])->assertRedirect('/admin/menu')->assertSessionHasNoErrors();

        $items = MenuItem::query()->orderBy('sort_order')->get();
        $this->assertCount(6, $items);
        [$products, $rental, $faq, $help, $catalog, $group] = $items->all();

        $this->assertNull($products->parent_id);
        $this->assertSame($products->id, $rental->parent_id);
        $this->assertSame($rental->id, $faq->parent_id);
        $this->assertSame($products->id, $help->parent_id);
        $this->assertNull($catalog->parent_id);
        $this->assertTrue($rental->auto_children);
        $this->assertTrue($catalog->open_new_tab);
        $this->assertNull($group->label);
        $this->assertNull($products->url);

        app()->setLocale('en');
        $menu = app(MainMenu::class)->tree();
        $this->assertSame(['Products', 'Catalog'], array_column($menu, 'label'));
        $this->assertSame(['Rental', 'Help'], array_column($menu[0]['children'], 'label'));
        $this->assertSame(['Rental FAQ'], array_column($menu[0]['children'][0]['children'], 'label'));

        // 编辑器按顺序读回扁平列表
        $this->get('/admin/menu')->assertOk()->assertSee('Rental FAQ');
    }

    public function test_dropdown_styles_and_automatic_categories_are_saved(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        Category::factory()->create(['name' => 'Rental LED']);

        $this->put('/admin/menu', ['items' => [
            $this->item(0, ['type' => 'route', 'route_key' => 'products', 'label' => '', 'auto_children' => 0, 'dropdown' => 'list']),
            $this->item(0, ['type' => 'route', 'route_key' => 'blog', 'label' => '', 'dropdown' => 'mega']),
            $this->item(1, ['label' => 'Guides', 'url' => '/blog/category/guides', 'dropdown' => 'mega', 'auto_children' => 1]),
        ]])->assertSessionHasNoErrors();

        [$products, $blog, $guides] = MenuItem::query()->orderBy('sort_order')->get()->all();
        $this->assertFalse($products->auto_children);
        $this->assertSame('list', $products->dropdown);
        $this->assertSame('mega', $blog->dropdown);
        // 只有一级菜单有下拉样式；只有分类和 Products 能自动带出分类
        $this->assertSame('list', $guides->dropdown);
        $this->assertFalse($guides->auto_children);

        app()->setLocale('en');
        $menu = app(MainMenu::class)->tree();
        $this->assertSame([], $menu[0]['children']);
        $this->assertSame('mega', $menu[1]['dropdown']);

        // 打开 Products 的自动分类后，前台立即出现分类
        $this->put('/admin/menu', ['items' => [
            $this->item(0, ['type' => 'route', 'route_key' => 'products', 'label' => '', 'auto_children' => 1, 'dropdown' => 'mega']),
        ]])->assertSessionHasNoErrors();

        app()->setLocale('en');
        $this->get('/')->assertOk()->assertSee('data-mega-menu', false)->assertSee('Rental LED');
    }

    public function test_unknown_dropdown_styles_are_rejected(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->put('/admin/menu', ['items' => [$this->item(0, ['dropdown' => 'huge'])]])->assertSessionHasErrors('items.0.dropdown');
    }

    public function test_the_editor_gets_the_targets_and_the_category_tree(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $led = Category::factory()->create(['name' => 'LED Screens']);
        Category::factory()->create(['name' => 'Rental', 'parent_id' => $led->id]);
        Category::factory()->inactive()->create(['name' => 'Retired']);

        $options = $this->get('/admin/menu')->assertOk()->viewData('options');

        $this->assertSame(['LED Screens', 'Rental', 'Retired'], array_column($options['targets']['category'], 'label'));
        $this->assertSame([0, 1, 0], array_column($options['targets']['category'], 'level'));
        $this->assertSame('分类已停用', $options['targets']['category'][2]['reason']);
        $this->assertSame('/category/'.$led->slug, $options['targets']['category'][0]['url']);
        $this->assertSame(['LED Screens'], array_column($options['categoryTree'], 'label'));
        $this->assertSame($led->id, $options['categoryTree'][0]['id']);
        $this->assertSame(['Rental'], array_column($options['categoryTree'][0]['children'], 'label'));
        $this->assertSame('/products', $options['routes']['products']['url']);
        $this->assertArrayHasKey('mega', $options['dropdowns']);
    }

    public function test_errors_are_shown_with_the_unsaved_menu(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->from('/admin/menu')->followingRedirects()->put('/admin/menu', ['items' => [
            $this->item(0, ['label' => 'Unsaved draft item', 'url' => '/draft']),
            $this->item(0, ['label' => 'Broken', 'url' => 'javascript:alert(1)']),
        ]])
            ->assertOk()
            // 编辑器拿到没保存的列表（old）和错误，错误挂到第 2 项上
            ->assertSee('Unsaved draft item')
            ->assertSee('items.1.url', false)
            ->assertSee('菜单没有保存，请修改下面的问题');

        // 数据库里还是原来的菜单
        $this->assertSame(5, MenuItem::query()->count());
        $this->assertFalse(MenuItem::query()->where('label', 'Unsaved draft item')->exists());
    }

    public function test_the_settings_page_preview_marks_the_mega_menu(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get('/admin/store-settings?tab=navigation')->assertOk()->assertSee('分类大菜单')->assertSee('自动显示分类');
    }

    public function test_the_whole_menu_can_be_removed(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->put('/admin/menu', [])->assertRedirect('/admin/menu')->assertSessionHasNoErrors();

        $this->assertSame(0, MenuItem::query()->count());
    }

    public function test_the_level_structure_is_checked(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $before = MenuItem::query()->count();

        // 第一项不是一级
        $this->put('/admin/menu', ['items' => [$this->item(1)]])->assertSessionHasErrors('items.0.depth');
        // 跳级
        $this->put('/admin/menu', ['items' => [$this->item(0), $this->item(2)]])->assertSessionHasErrors('items.1.depth');
        // 第四级
        $this->put('/admin/menu', ['items' => [$this->item(0), $this->item(1), $this->item(2), $this->item(3)]])->assertSessionHasErrors('items.3.depth');
        // 自动组不能有子菜单
        $this->put('/admin/menu', ['items' => [
            $this->item(0, ['type' => 'group', 'route_key' => 'categories']),
            $this->item(1),
        ]])->assertSessionHasErrors('items.1.depth');

        $this->assertSame($before, MenuItem::query()->count());
    }

    public function test_targets_and_urls_are_checked(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->put('/admin/menu', ['items' => [
            $this->item(0, ['url' => 'javascript:alert(1)']),
            $this->item(0, ['url' => '//evil.example']),
            $this->item(0, ['type' => 'category', 'target_id' => 999999]),
            $this->item(0, ['type' => 'product', 'target_id' => '']),
            $this->item(0, ['type' => 'route', 'route_key' => 'admin']),
            $this->item(0, ['type' => 'group', 'route_key' => 'everything']),
            $this->item(0, ['type' => 'nope']),
        ]])->assertSessionHasErrors(['items.0.url', 'items.1.url', 'items.6.type']);

        $this->put('/admin/menu', ['items' => [
            $this->item(0, ['type' => 'category', 'target_id' => 999999]),
            $this->item(0, ['type' => 'product', 'target_id' => '']),
            $this->item(0, ['type' => 'route', 'route_key' => 'admin']),
            $this->item(0, ['type' => 'group', 'route_key' => 'everything']),
            $this->item(0, ['label' => '', 'url' => '']),
        ]])->assertSessionHasErrors(['items.0.target_id', 'items.1.target_id', 'items.2.route_key', 'items.3.route_key', 'items.4.url', 'items.4.label']);

        $tooMany = array_fill(0, MenuItem::MAX_ITEMS + 1, $this->item(0));
        $this->put('/admin/menu', ['items' => $tooMany])->assertSessionHasErrors('items');
    }

    public function test_the_default_menu_can_be_restored(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        MenuItem::query()->delete();
        MenuItem::factory()->create(['label' => 'Custom']);

        $this->post('/admin/menu/reset')->assertRedirect('/admin/menu');

        $this->assertSame(
            ['products', 'projects', 'quote', 'blog', 'header_pages'],
            MenuItem::query()->orderBy('sort_order')->pluck('route_key')->all(),
        );

        $products = MenuItem::query()->where('route_key', 'products')->sole();
        $this->assertTrue($products->auto_children);
        $this->assertSame('mega', $products->dropdown);
    }

    public function test_view_only_admins_cannot_change_the_menu(): void
    {
        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::MenusView])->create(), 'admin');

        $this->get('/admin/menu')->assertOk()->assertSee('只读')->assertSee('adminMenuEditor', false)->assertDontSee('openAdd(', false)->assertDontSee('menu-drawer-title', false);
        $this->put('/admin/menu', ['items' => [$this->item(0)]])->assertForbidden();
        $this->post('/admin/menu/reset')->assertForbidden();

        $this->assertSame(5, MenuItem::query()->count());
    }

    public function test_admins_without_menu_permissions_cannot_open_it(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');

        $this->get('/admin/menu')->assertForbidden();
        $this->put('/admin/menu', ['items' => []])->assertForbidden();
    }

    public function test_the_menu_is_in_the_admin_navigation(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');

        $this->get('/admin')->assertOk()->assertSee(route('admin.menu.edit'), false);
    }

    public function test_pages_still_open_before_the_menu_table_is_migrated(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        // 模拟升级后还没运行迁移（不真的删表：DDL 会提交测试事务）
        Schema::partialMock()->shouldReceive('hasTable')->with('menu_items')->andReturn(false);

        $this->get('/admin/store-settings?tab=navigation')->assertOk()->assertSee('php artisan migrate');
        $this->get('/admin/menu')->assertRedirect(route('admin.dashboard'))->assertSessionHas('error');
    }
}
