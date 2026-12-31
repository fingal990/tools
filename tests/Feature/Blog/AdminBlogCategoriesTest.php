<?php

namespace Tests\Feature\Blog;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBlogCategoriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
    }

    public function test_categories_can_be_listed_and_created(): void
    {
        $guides = BlogCategory::factory()->create(['name' => 'Guides', 'name_zh' => '选购指南']);
        BlogPost::factory()->count(2)->create(['blog_category_id' => $guides->id]);

        $this->get('/admin/blog-categories')->assertOk()->assertSee('选购指南')->assertSee('/blog/category/guides');
        $this->get('/admin')->assertSee(route('admin.blog-categories.index'));
        $this->get('/admin/blog-categories/create')->assertOk()->assertSee('新增博客分类');

        $this->post('/admin/blog-categories', [
            'name' => 'Installation Tips',
            'name_zh' => '安装技巧',
            'description' => 'How to install',
            'is_active' => '1',
            'sort_order' => '3',
        ])->assertRedirect('/admin/blog-categories')->assertSessionHasNoErrors();

        $category = BlogCategory::query()->where('name', 'Installation Tips')->sole();
        $this->assertSame('installation-tips', $category->slug);
        $this->assertSame('安装技巧', $category->name_zh);
        $this->assertSame(3, $category->sort_order);
        $this->assertTrue($category->is_active);
    }

    public function test_categories_can_be_updated_and_toggled(): void
    {
        $category = BlogCategory::factory()->create(['name' => 'News']);

        $this->get("/admin/blog-categories/{$category->id}/edit")->assertOk()->assertSee('编辑博客分类');

        $this->put("/admin/blog-categories/{$category->id}", ['name' => 'Store News', 'slug' => 'news', 'is_active' => '0'])
            ->assertRedirect("/admin/blog-categories/{$category->id}/edit")
            ->assertSessionHasNoErrors();

        $category->refresh();
        $this->assertSame('Store News', $category->name);
        $this->assertFalse($category->is_active);

        $this->patchJson("/admin/blog-categories/{$category->id}/toggle", ['field' => 'is_active', 'value' => true])->assertOk();
        $this->assertTrue($category->fresh()->is_active);
    }

    public function test_slugs_must_be_unique(): void
    {
        BlogCategory::factory()->create(['slug' => 'news']);

        $this->post('/admin/blog-categories', ['name' => 'Other', 'slug' => 'news'])->assertSessionHasErrors('slug');
        $this->post('/admin/blog-categories', ['name' => ''])->assertSessionHasErrors('name');
    }

    public function test_deleting_a_category_uncategorizes_its_posts(): void
    {
        $category = BlogCategory::factory()->create();
        $post = BlogPost::factory()->create(['blog_category_id' => $category->id]);

        $this->get('/admin/blog-categories')->assertSee('这个分类下的 1 篇文章会变成未分类，文章本身不受影响。');

        $this->delete("/admin/blog-categories/{$category->id}")
            ->assertRedirect('/admin/blog-categories')
            ->assertSessionHas('success', '博客分类已删除，1 篇文章变成了未分类。');

        $this->assertModelMissing($category);
        $this->assertModelExists($post);
        $this->assertNull($post->fresh()->blog_category_id);
    }

    public function test_the_edit_page_counts_posts_and_links_to_the_storefront_only_when_active(): void
    {
        $category = BlogCategory::factory()->create(['name' => 'Guides', 'is_active' => true]);
        BlogPost::factory()->count(2)->create(['blog_category_id' => $category->id]);
        BlogPost::factory()->create();
        $storefrontUrl = route('blog.category', $category);

        $this->get(route('admin.blog-categories.edit', $category))->assertOk()
            ->assertSee('关联文章')
            ->assertSee('>2 篇</span>', false)
            ->assertSee('href="'.$storefrontUrl.'"', false)
            ->assertSee('这个分类下的 2 篇文章会变成未分类，文章本身不受影响。');
        $this->get($storefrontUrl)->assertOk();

        $category->update(['is_active' => false]);

        $this->get(route('admin.blog-categories.edit', $category))->assertOk()
            ->assertSee('>2 篇</span>', false)
            ->assertDontSee($storefrontUrl, false);
        $this->get($storefrontUrl)->assertNotFound();
    }

    public function test_view_only_access(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['blog_categories.view'])->create(), 'admin');
        $category = BlogCategory::factory()->create();

        $this->get('/admin/blog-categories')->assertOk()->assertDontSee('新增分类')
            ->assertDontSee('action="'.route('admin.blog-categories.destroy', $category).'"', false);
        $this->get("/admin/blog-categories/{$category->id}/edit")->assertOk()->assertSee('只读');
        $this->get('/admin/blog-categories/create')->assertForbidden();
        $this->post('/admin/blog-categories', ['name' => 'x'])->assertForbidden();
        $this->put("/admin/blog-categories/{$category->id}", ['name' => 'x'])->assertForbidden();
        $this->patchJson("/admin/blog-categories/{$category->id}/toggle", ['field' => 'is_active', 'value' => false])->assertForbidden();
        $this->delete("/admin/blog-categories/{$category->id}")->assertForbidden();

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get('/admin/blog-categories')->assertForbidden();
    }
}
