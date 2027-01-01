<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\Banner;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 离开页面提醒（x-unsaved-guard，resources/js/admin/components/unsaved-guard.js）：
 * 新建 / 编辑页和店铺设置的表单带上它；只读页面不带；商品编辑页、分类树、导航菜单有自己的提醒，不重复加。
 */
class UnsavedChangesGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_and_edit_pages_warn_before_leaving_unsaved_changes(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $category = Category::factory()->create();
        $post = BlogPost::factory()->create();
        $banner = Banner::factory()->create();

        foreach ([
            route('admin.categories.create'),
            route('admin.categories.edit', $category),
            route('admin.blog-posts.edit', $post),
            route('admin.banners.edit', $banner),
        ] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame('false', $this->guard($html), $url);
            $this->assertSame(1, substr_count($html, 'x-unsaved-guard'), $url);
        }
    }

    public function test_after_a_failed_save_the_page_already_counts_as_changed(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $category = Category::factory()->create();
        $edit = route('admin.categories.edit', $category);

        $this->from($edit)->put(route('admin.categories.update', $category), ['name' => ''])->assertRedirect($edit);

        $this->assertSame('true', $this->guard($this->get($edit)->assertOk()->getContent()));
    }

    public function test_store_settings_warn_before_leaving_unsaved_changes(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $html = $this->get(route('admin.settings.edit'))->assertOk()->getContent();

        $this->assertSame('false', $this->guard($html));
        $this->assertMatchesRegularExpression('/<form method="POST" action="'.preg_quote(route('admin.settings.update'), '/').'"[^>]*x-unsaved-guard=/', $html);
    }

    public function test_read_only_pages_do_not_warn(): void
    {
        $category = Category::factory()->create();
        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::CategoriesView, AdminPermission::SettingsView])->create(), 'admin');

        $this->get(route('admin.categories.edit', $category))->assertOk()->assertSee('只能查看')->assertDontSee('x-unsaved-guard', false);
        $this->get(route('admin.settings.edit'))->assertOk()->assertDontSee('x-unsaved-guard', false);
    }

    public function test_pages_with_their_own_warning_do_not_get_a_second_one(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $product = Product::factory()->create();

        $this->get(route('admin.products.edit', $product))->assertOk()->assertSee('adminStudio')->assertDontSee('x-unsaved-guard', false);
        $this->get(route('admin.categories.index'))->assertOk()->assertSee('adminCategoryTree')->assertDontSee('x-unsaved-guard', false);
        $this->get(route('admin.menu.edit'))->assertOk()->assertSee('adminMenuEditor')->assertDontSee('x-unsaved-guard', false);
    }

    /**
     * The x-unsaved-guard value on the page's form, or null without one.
     */
    private function guard(string $html): ?string
    {
        return preg_match('/<form\b[^>]*\sx-unsaved-guard="([^"]*)"/', $html, $match) ? $match[1] : null;
    }
}
