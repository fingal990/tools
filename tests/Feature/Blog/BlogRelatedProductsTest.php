<?php

namespace Tests\Feature\Blog;

use App\Models\Admin;
use App\Models\BlogPost;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlogRelatedProductsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<int>  $productIds
     * @return array<string, mixed>
     */
    private function form(array $productIds): array
    {
        return ['title' => 'Guide', 'content' => '<p>Body</p>', 'is_published' => '1', 'product_ids' => $productIds];
    }

    public function test_products_are_saved_in_the_chosen_order(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        [$a, $b, $c] = Product::factory()->count(3)->create()->all();

        $this->get('/admin/blog-posts/create')->assertOk()->assertSee('相关商品')->assertSee($a->name);

        $this->post('/admin/blog-posts', $this->form([$c->id, $a->id]))->assertSessionHasNoErrors();
        $post = BlogPost::query()->sole();
        $this->assertSame([$c->id, $a->id], $post->products->pluck('id')->all());

        $this->put("/admin/blog-posts/{$post->id}", $this->form([$b->id, $c->id, $a->id]))->assertSessionHasNoErrors();
        $this->assertSame([$b->id, $c->id, $a->id], $post->fresh()->products->pluck('id')->all());

        // 不提交 product_ids 表示清空
        $this->put("/admin/blog-posts/{$post->id}", ['title' => 'Guide', 'content' => '<p>Body</p>'])->assertSessionHasNoErrors();
        $this->assertCount(0, $post->fresh()->products);
    }

    public function test_product_selection_is_validated(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $ids = Product::factory()->count(9)->create()->pluck('id')->all();

        $this->post('/admin/blog-posts', $this->form($ids))->assertSessionHasErrors(['product_ids' => '最多关联 8 个商品。']);
        $this->post('/admin/blog-posts', $this->form([999999]))->assertSessionHasErrors(['product_ids.0' => '选择的商品不存在，可能已被删除。']);
        $this->post('/admin/blog-posts', $this->form([$ids[0], $ids[0]]))->assertSessionHasErrors('product_ids.0');

        $this->assertSame(0, BlogPost::query()->count());
    }

    public function test_linked_inactive_products_stay_selectable_in_the_admin(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $hidden = Product::factory()->create(['name' => 'Retired lamp', 'is_active' => false]);
        Product::factory()->create(['name' => 'Unlinked retired', 'is_active' => false]);
        $post = BlogPost::factory()->create();
        $post->products()->attach($hidden->id, ['sort_order' => 0]);

        $this->get("/admin/blog-posts/{$post->id}/edit")
            ->assertOk()
            ->assertSee('Retired lamp')
            ->assertSee('已下架')
            ->assertDontSee('Unlinked retired');
    }

    public function test_the_post_page_shows_only_active_products(): void
    {
        $shown = Product::factory()->create(['name' => 'Bright strip']);
        $hidden = Product::factory()->create(['name' => 'Retired lamp', 'is_active' => false]);
        $post = BlogPost::factory()->create();
        $post->products()->attach([$shown->id => ['sort_order' => 1], $hidden->id => ['sort_order' => 0]]);

        $this->get("/blog/{$post->slug}")
            ->assertOk()
            ->assertSee('Related products')
            ->assertSee('Bright strip')
            ->assertSee(route('products.show', $shown))
            ->assertDontSee('Retired lamp');

        $empty = BlogPost::factory()->create();
        $this->get("/blog/{$empty->slug}")->assertOk()->assertDontSee('Related products');
    }

    public function test_deleting_a_product_removes_the_link(): void
    {
        $product = Product::factory()->create();
        $post = BlogPost::factory()->create();
        $post->products()->attach($product->id, ['sort_order' => 0]);

        $product->delete();

        $this->assertCount(0, $post->fresh()->products);
        $this->assertDatabaseCount('blog_post_product', 0);
    }
}
