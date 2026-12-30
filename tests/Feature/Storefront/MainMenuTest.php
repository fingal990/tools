<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Product;
use App\Support\MainMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 前台主导航（网站内容 → 导航菜单）。
 */
class MainMenuTest extends TestCase
{
    use RefreshDatabase;

    private function menu(bool $includeHidden = false): array
    {
        MainMenu::flush();

        return app(MainMenu::class)->tree($includeHidden);
    }

    /**
     * @return list<string>
     */
    private function labels(array $nodes): array
    {
        return array_column($nodes, 'label');
    }

    public function test_the_default_menu_lists_every_category_under_products(): void
    {
        $led = Category::factory()->create(['name' => 'LED Screens', 'sort_order' => 1]);
        Category::factory()->create(['name' => 'Rental', 'parent_id' => $led->id]);
        Category::factory()->create(['name' => 'Modules', 'sort_order' => 2]);
        Category::factory()->inactive()->create(['name' => 'Hidden']);
        Category::factory()->inactive()->create(['name' => 'Hidden child', 'parent_id' => $led->id]);
        Page::factory()->create(['title' => 'About us', 'show_in_header' => true]);

        $menu = $this->menu();

        $this->assertSame(['Products', 'Projects', 'Get a Quote', 'Blog', 'About us'], $this->labels($menu));
        $this->assertSame(route('products.index'), $menu[0]['url']);
        $this->assertSame('mega', $menu[0]['dropdown']);
        $this->assertSame('list', $menu[1]['dropdown']);
        $this->assertSame(['LED Screens', 'Modules'], $this->labels($menu[0]['children']));
        $this->assertSame(['Rental'], $this->labels($menu[0]['children'][0]['children']));
        $this->assertSame(route('categories.show', $led), $menu[0]['children'][0]['url']);
        $this->assertSame('list', $menu[0]['children'][0]['dropdown']);

        // 新建的分类自动出现（分类保存时清空菜单缓存）
        app(MainMenu::class)->tree();
        Category::factory()->create(['name' => 'Posters', 'sort_order' => 3]);
        $this->assertSame(['LED Screens', 'Modules', 'Posters'], $this->labels(app(MainMenu::class)->tree()[0]['children']));
    }

    public function test_items_added_by_hand_come_before_the_automatic_categories(): void
    {
        Category::factory()->create(['name' => 'Indoor']);
        $products = MenuItem::query()->where('route_key', 'products')->sole();
        MenuItem::factory()->create(['label' => 'New arrivals', 'url' => '/products?sort=newest', 'parent_id' => $products->id]);

        $children = $this->menu()[0]['children'];

        $this->assertSame(['New arrivals', 'Indoor'], $this->labels($children));

        $products->update(['auto_children' => false]);
        $this->assertSame(['New arrivals'], $this->labels($this->menu()[0]['children']));
    }

    public function test_automatic_categories_stop_at_three_levels(): void
    {
        $one = Category::factory()->create(['name' => 'One']);
        $two = Category::factory()->create(['name' => 'Two', 'parent_id' => $one->id]);
        Category::factory()->create(['name' => 'Three', 'parent_id' => $two->id]);

        $menu = $this->menu();

        $this->assertSame(['Two'], $this->labels($menu[0]['children'][0]['children']));
        $this->assertSame([], $menu[0]['children'][0]['children'][0]['children']);
    }

    public function test_only_top_level_items_open_a_mega_menu(): void
    {
        MenuItem::query()->delete();
        $parent = MenuItem::factory()->create(['label' => 'Top', 'dropdown' => 'mega']);
        MenuItem::factory()->create(['label' => 'Child', 'dropdown' => 'mega', 'parent_id' => $parent->id]);

        $menu = $this->menu();

        $this->assertSame('mega', $menu[0]['dropdown']);
        $this->assertSame('list', $menu[0]['children'][0]['dropdown']);
    }

    public function test_the_admin_preview_marks_automatic_categories(): void
    {
        $preview = $this->menu(includeHidden: true);

        $this->assertTrue($preview[0]['auto']);
        $this->assertSame('mega', $preview[0]['dropdown']);
        $this->assertFalse($preview[1]['auto']);
    }

    public function test_an_empty_table_falls_back_to_the_default_menu(): void
    {
        MenuItem::query()->delete();
        Category::factory()->create(['name' => 'Outdoor']);

        $menu = $this->menu();

        $this->assertSame(['Products', 'Projects', 'Get a Quote', 'Blog'], $this->labels($menu));
        $this->assertSame(['Outdoor'], $this->labels($menu[0]['children']));
    }

    public function test_items_point_at_catalog_content_and_hide_when_it_goes_away(): void
    {
        MenuItem::query()->delete();
        $category = Category::factory()->create(['name' => 'Outdoor']);
        $product = Product::factory()->create(['name' => 'P10 Billboard']);
        $page = Page::factory()->create(['title' => 'Warranty']);
        $draft = Page::factory()->create(['title' => 'Draft page', 'is_published' => false]);

        $parent = MenuItem::factory()->target('category', $category->id)->create(['sort_order' => 1, 'label' => 'Outdoor LED']);
        MenuItem::factory()->target('product', $product->id)->create(['parent_id' => $parent->id]);
        MenuItem::factory()->target('page', $page->id)->create(['sort_order' => 2, 'open_new_tab' => true]);
        MenuItem::factory()->target('page', $draft->id)->create(['sort_order' => 3]);
        MenuItem::factory()->create(['label' => 'Off', 'is_active' => false, 'sort_order' => 4]);
        MenuItem::factory()->create(['label' => 'Catalog PDF', 'url' => 'https://cdn.example.com/catalog.pdf', 'sort_order' => 5]);

        $menu = $this->menu();

        $this->assertSame(['Outdoor LED', 'Warranty', 'Catalog PDF'], $this->labels($menu));
        $this->assertSame(['P10 Billboard'], $this->labels($menu[0]['children']));
        $this->assertSame(route('products.show', $product), $menu[0]['children'][0]['url']);
        $this->assertTrue($menu[1]['new_tab']);

        // 后台预览列出隐藏的项和原因
        $preview = $this->menu(includeHidden: true);
        $this->assertSame(['Outdoor LED', 'Warranty', 'Draft page', 'Off', 'Catalog PDF'], $this->labels($preview));
        $this->assertSame('页面未发布', $preview[2]['hidden']);
        $this->assertSame('已停用', $preview[3]['hidden']);

        // 商品下架、分类停用后自动隐藏（模型事件清空缓存）
        app(MainMenu::class)->tree();
        $product->update(['is_active' => false]);
        $this->assertSame([], app(MainMenu::class)->tree()[0]['children']);

        $category->update(['is_active' => false]);
        $this->assertSame(['Warranty', 'Catalog PDF'], $this->labels(app(MainMenu::class)->tree()));
    }

    public function test_category_items_can_list_their_sub_categories_automatically(): void
    {
        MenuItem::query()->delete();
        $root = Category::factory()->create(['name' => 'Indoor']);
        $child = Category::factory()->create(['name' => 'Fine pitch', 'parent_id' => $root->id]);
        Category::factory()->create(['name' => 'COB', 'parent_id' => $child->id]);
        $grandchild = Category::factory()->create(['name' => 'GOB', 'parent_id' => $child->id]);
        Category::factory()->create(['name' => 'Too deep', 'parent_id' => $grandchild->id]);

        MenuItem::factory()->target('category', $root->id)->create(['auto_children' => true]);

        $menu = $this->menu();

        $this->assertSame(['Fine pitch'], $this->labels($menu[0]['children']));
        $this->assertSame(['COB', 'GOB'], $this->labels($menu[0]['children'][0]['children']));
        // 最多三级
        $this->assertSame([], $menu[0]['children'][0]['children'][1]['children']);
    }

    public function test_items_deeper_than_three_levels_are_cut(): void
    {
        MenuItem::query()->delete();
        $one = MenuItem::factory()->create(['label' => 'One']);
        $two = MenuItem::factory()->create(['label' => 'Two', 'parent_id' => $one->id]);
        $three = MenuItem::factory()->create(['label' => 'Three', 'parent_id' => $two->id]);
        MenuItem::factory()->create(['label' => 'Four', 'parent_id' => $three->id]);

        $menu = $this->menu();

        $this->assertSame('Three', $menu[0]['children'][0]['children'][0]['label']);
        $this->assertSame([], $menu[0]['children'][0]['children'][0]['children']);
    }

    public function test_the_header_renders_three_levels_and_marks_the_current_page(): void
    {
        MenuItem::query()->delete();
        $one = MenuItem::factory()->route('projects')->create(['label' => 'Our work']);
        $two = MenuItem::factory()->create(['label' => 'Stadiums', 'url' => '/projects?type=stadium', 'parent_id' => $one->id]);
        MenuItem::factory()->create(['label' => 'Europe', 'url' => 'https://eu.example.com/', 'open_new_tab' => true, 'parent_id' => $two->id]);
        MainMenu::flush();

        $this->get('/projects')
            ->assertOk()
            ->assertSee('group/l1', false)
            ->assertSee('Our work')
            ->assertSee('Stadiums')
            ->assertSee('href="https://eu.example.com/"', false)
            ->assertSee('target="_blank" rel="noopener"', false)
            ->assertSee('id="mobile-menu"', false)
            ->assertSee('aria-current="page"', false);

        $this->get('/')->assertOk()->assertDontSee('aria-current="page"', false);
    }

    public function test_products_opens_a_category_mega_menu(): void
    {
        $rental = Category::factory()->create(['name' => 'Rental LED', 'sort_order' => 1]);
        $indoor = Category::factory()->create(['name' => 'Indoor Rental', 'parent_id' => $rental->id]);
        $poster = Category::factory()->create(['name' => 'Poster Display', 'sort_order' => 2]);
        MainMenu::flush();

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('x-data="megaMenu(0)"', $html);
        $this->assertSame(1, substr_count($html, 'data-mega-menu'));
        // 左栏：顶级分类；第一个默认选中
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('categories.show', $rental), '#').'"\s+data-active#', $html);
        // 右栏：子分类和「View all」，没有子分类的只有「View all」
        $this->assertSame(2, substr_count($html, 'data-mega-panel'));
        $this->assertStringContainsString('href="'.route('categories.show', $indoor).'"', $html);
        $this->assertSame(2, substr_count($html, 'View all <span class="sr-only">'));
        $this->assertStringContainsString('View all <span class="sr-only">Poster Display</span>', $html);
        $this->assertStringContainsString(route('categories.show', $poster), $html);

        // 当前分类：大菜单默认选中它，并标记 aria-current
        $html = $this->get(route('categories.show', $poster))->assertOk()->getContent();
        $this->assertStringContainsString('x-data="megaMenu(1)"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
    }

    public function test_list_dropdowns_keep_the_simple_menu(): void
    {
        Category::factory()->create(['name' => 'Rental LED']);
        MenuItem::query()->where('route_key', 'products')->update(['dropdown' => 'list']);
        MainMenu::flush();

        $this->get('/')
            ->assertOk()
            ->assertDontSee('data-mega-menu', false)
            ->assertSee('group-hover/l1:visible', false)
            ->assertSee('Rental LED');
    }

    public function test_an_empty_menu_hides_the_navigation_bar(): void
    {
        MenuItem::query()->delete();
        MenuItem::factory()->create(['is_active' => false]);
        MainMenu::flush();

        $this->get('/')->assertOk()->assertDontSee('id="mobile-menu"', false)->assertDontSee('aria-controls="mobile-menu"', false);
    }
}
