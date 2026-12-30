<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use App\Support\MainMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CategoryTreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
    }

    /**
     * @return array<string, Category>
     */
    private function tree(): array
    {
        $rental = Category::factory()->create(['name' => 'Rental', 'sort_order' => 1]);
        $fixed = Category::factory()->create(['name' => 'Fixed', 'sort_order' => 0]);
        $indoor = Category::factory()->create(['name' => 'Indoor Rental', 'parent_id' => $rental->id, 'sort_order' => 0]);
        $outdoor = Category::factory()->create(['name' => 'Outdoor Rental', 'parent_id' => $rental->id, 'sort_order' => 1]);
        $transparent = Category::factory()->create(['name' => 'Transparent', 'sort_order' => 2]);

        return compact('rental', 'fixed', 'indoor', 'outdoor', 'transparent');
    }

    public function test_the_list_shows_categories_in_tree_order(): void
    {
        $c = $this->tree();
        $c['indoor']->update(['is_active' => false]);
        Product::factory()->count(2)->create()->each(fn (Product $p) => $p->categories()->attach($c['indoor']));
        $deep = Category::factory()->create(['name' => 'Stage', 'parent_id' => $c['indoor']->id]);

        $response = $this->get('/admin/categories')->assertOk()->assertSee('form="category-tree-form"', false)->assertSee('adminCategoryTree(', false);

        $items = collect($response->viewData('items'));
        $this->assertSame(
            [[$c['fixed']->id, 0], [$c['rental']->id, 0], [$c['indoor']->id, 1], [$deep->id, 2], [$c['outdoor']->id, 1], [$c['transparent']->id, 0]],
            $items->map(fn (array $row) => [$row['id'], $row['depth']])->all(),
        );

        $indoor = $items->firstWhere('id', $c['indoor']->id);
        $this->assertSame(2, $indoor['products']);
        $this->assertFalse($indoor['active']);
        $this->assertNull($indoor['front_url']);
        $this->assertSame(route('admin.products.index', ['category' => $c['indoor']->id]), $indoor['products_url']);
        $this->assertSame(route('admin.categories.create', ['parent' => $c['indoor']->id]), $indoor['child_url']);
        $this->assertTrue($items->firstWhere('id', $deep->id)['hidden_by_parent']);
    }

    public function test_saving_the_tree_moves_and_reorders_categories_in_place(): void
    {
        $c = $this->tree();
        $product = Product::factory()->create();
        $product->categories()->attach($c['transparent']);
        Cache::put(MainMenu::CACHE_KEY.'.en', ['stale'], 3600);

        // 透明屏拖到租赁屏下面（第一个子分类），固装屏排到最后
        $this->put('/admin/categories/tree', ['items' => [
            ['id' => $c['rental']->id, 'depth' => 0],
            ['id' => $c['transparent']->id, 'depth' => 1],
            ['id' => $c['indoor']->id, 'depth' => 1],
            ['id' => $c['outdoor']->id, 'depth' => 2],
            ['id' => $c['fixed']->id, 'depth' => 0],
        ]])->assertRedirect('/admin/categories')->assertSessionHasNoErrors()->assertSessionHas('success', '分类结构已保存，5 个分类调整了位置。');

        $this->assertSame([null, 0], [$c['rental']->fresh()->parent_id, $c['rental']->fresh()->sort_order]);
        $this->assertSame([$c['rental']->id, 0], [$c['transparent']->fresh()->parent_id, $c['transparent']->fresh()->sort_order]);
        $this->assertSame([$c['rental']->id, 1], [$c['indoor']->fresh()->parent_id, $c['indoor']->fresh()->sort_order]);
        $this->assertSame([$c['indoor']->id, 0], [$c['outdoor']->fresh()->parent_id, $c['outdoor']->fresh()->sort_order]);
        $this->assertSame([null, 1], [$c['fixed']->fresh()->parent_id, $c['fixed']->fresh()->sort_order]);

        // 分类没有删除重建：id 和商品关系都还在
        $this->assertSame(5, Category::query()->count());
        $this->assertTrue($product->categories()->whereKey($c['transparent']->id)->exists());
        $this->assertFalse(Cache::has(MainMenu::CACHE_KEY.'.en'));

        // 再保存一次同样的结构：没有变化
        $this->put('/admin/categories/tree', ['items' => [
            ['id' => $c['rental']->id, 'depth' => 0],
            ['id' => $c['transparent']->id, 'depth' => 1],
            ['id' => $c['indoor']->id, 'depth' => 1],
            ['id' => $c['outdoor']->id, 'depth' => 2],
            ['id' => $c['fixed']->id, 'depth' => 0],
        ]])->assertSessionHas('success', '分类结构没有变化。');
    }

    public function test_the_tree_must_list_every_category_without_skipping_levels(): void
    {
        $c = $this->tree();
        $all = fn (array $depths) => array_map(fn (string $key, int $depth) => ['id' => $c[$key]->id, 'depth' => $depth], array_keys($depths), $depths);

        // 少了一个分类（例如别人刚添加了分类）
        $this->put('/admin/categories/tree', ['items' => array_slice($all(['rental' => 0, 'fixed' => 0, 'indoor' => 0, 'outdoor' => 0, 'transparent' => 0]), 0, 4)])
            ->assertSessionHasErrors(['items' => '分类列表已经变化（可能有人新增或删除了分类），请刷新页面后重新调整。']);

        // 不存在的分类
        $this->put('/admin/categories/tree', ['items' => [...$all(['rental' => 0, 'fixed' => 0, 'indoor' => 0, 'outdoor' => 0, 'transparent' => 0]), ['id' => 999999, 'depth' => 0]]])
            ->assertSessionHasErrors('items');

        // 跳级、第一项不是顶级
        $this->put('/admin/categories/tree', ['items' => $all(['rental' => 0, 'indoor' => 2, 'fixed' => 0, 'outdoor' => 0, 'transparent' => 0])])
            ->assertSessionHasErrors(['items' => '分类层级不连续，请刷新页面后重试。']);
        $this->put('/admin/categories/tree', ['items' => $all(['rental' => 1, 'indoor' => 1, 'fixed' => 0, 'outdoor' => 0, 'transparent' => 0])])
            ->assertSessionHasErrors('items');

        // 重复的分类
        $this->put('/admin/categories/tree', ['items' => [['id' => $c['rental']->id, 'depth' => 0], ['id' => $c['rental']->id, 'depth' => 0]]])
            ->assertSessionHasErrors('items.0.id');

        $this->assertSame($c['rental']->id, $c['indoor']->fresh()->parent_id);
    }

    public function test_view_only_admins_cannot_reorder(): void
    {
        $c = $this->tree();
        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::CategoriesView])->create(), 'admin');

        $this->get('/admin/categories')->assertOk()
            ->assertDontSee('form="category-tree-form"', false)->assertDontSee('draggable="true"', false)
            ->assertViewHas('canCreate', false)->assertViewHas('canDelete', false);
        $this->put('/admin/categories/tree', ['items' => [['id' => $c['rental']->id, 'depth' => 0]]])->assertForbidden();

        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');
        $this->get('/admin/categories')->assertForbidden();
    }

    public function test_deleting_from_the_tree_submits_the_shared_delete_form(): void
    {
        $c = $this->tree();

        $response = $this->get('/admin/categories')->assertOk();
        // category-tree.js 的 remove() 把分类的 destroy_url 填进这个表单再提交
        $this->assertMatchesRegularExpression(
            '#<form id="category-delete-form" method="POST"[^>]*>\s*<input type="hidden" name="_token"[^>]*>\s*<input type="hidden" name="_method" value="DELETE">#',
            $response->getContent(),
        );
        $destroyUrl = collect($response->viewData('items'))->firstWhere('id', $c['rental']->id)['destroy_url'];

        $this->delete($destroyUrl)->assertRedirect('/admin/categories')->assertSessionHas('success', '分类已删除。');

        $this->assertModelMissing($c['rental']);
        $this->assertNull($c['indoor']->fresh()->parent_id);

        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::CategoriesView])->create(), 'admin');
        $this->get('/admin/categories')->assertOk()->assertDontSee('id="category-delete-form"', false);
    }

    public function test_save_and_continue_keeps_the_parent_and_appends_at_the_end(): void
    {
        $c = $this->tree();

        $this->get('/admin/categories/create?parent='.$c['rental']->id)->assertOk()->assertSee('保存并继续添加')
            ->assertViewHas('category', fn (Category $category) => $category->parent_id === $c['rental']->id);
        $this->get('/admin/categories/create?parent=999999')->assertOk()
            ->assertViewHas('category', fn (Category $category) => $category->parent_id === null);

        $this->post('/admin/categories', ['name' => 'Stage Rental', 'parent_id' => $c['rental']->id, 'is_active' => '1', '_continue' => '1'])
            ->assertRedirect('/admin/categories/create?parent='.$c['rental']->id)
            ->assertSessionHas('success', '分类「Stage Rental」已添加，继续添加下一个。');

        // 排序留空：排在同级最后
        $this->assertSame(2, Category::query()->where('name', 'Stage Rental')->value('sort_order'));

        $this->post('/admin/categories', ['name' => 'Poster', 'is_active' => '1', '_continue' => '1'])->assertRedirect('/admin/categories/create');
        $this->assertSame(3, Category::query()->where('name', 'Poster')->value('sort_order'));

        // 编辑时排序留空、上级不变：保持原来的位置
        $this->put("/admin/categories/{$c['fixed']->id}", ['name' => 'Fixed', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(0, $c['fixed']->fresh()->sort_order);
    }

    public function test_the_form_is_full_width_and_links_to_the_products(): void
    {
        $c = $this->tree();
        Product::factory()->create()->categories()->attach($c['fixed']);

        $this->get("/admin/categories/{$c['fixed']->id}/edit")->assertOk()
            ->assertDontSee('mx-auto w-full max-w-5xl', false)
            ->assertSee('本分类商品')
            ->assertSee(route('admin.products.index', ['category' => $c['fixed']->id]), false)
            ->assertSee(route('admin.categories.create', ['parent' => $c['fixed']->id]), false)
            ->assertDontSee('保存并继续添加');
    }
}
