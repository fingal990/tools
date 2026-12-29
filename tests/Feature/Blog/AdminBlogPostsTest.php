<?php

namespace Tests\Feature\Blog;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBlogPostsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
    }

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'title' => 'How to choose LED strips',
            'title_zh' => '如何选择 LED 灯带',
            'excerpt' => 'A short guide',
            'content' => '<p>Look at the brightness first.</p>',
            'content_zh' => '<p>先看亮度。</p>',
            'is_published' => '0',
            ...$overrides,
        ];
    }

    public function test_drafts_can_be_created(): void
    {
        $category = BlogCategory::factory()->create();

        $this->get('/admin/blog-posts/create')->assertOk()->assertSee('写文章')->assertSee('定时发布');
        $this->get('/admin')->assertSee(route('admin.blog-posts.index'));

        $response = $this->post('/admin/blog-posts', $this->form(['blog_category_id' => $category->id]))->assertSessionHasNoErrors();

        $post = BlogPost::query()->sole();
        $response->assertRedirect("/admin/blog-posts/{$post->id}/edit")->assertSessionHas('success', '文章已创建（草稿，前台看不到）。');
        $this->assertSame('how-to-choose-led-strips', $post->slug);
        $this->assertSame('draft', $post->status());
        $this->assertNull($post->published_at);
        $this->assertSame($category->id, $post->blog_category_id);
    }

    public function test_publishing_without_a_time_publishes_now(): void
    {
        $this->post('/admin/blog-posts', $this->form(['is_published' => '1', 'published_at' => '']))
            ->assertSessionHas('success', '文章已创建并已发布。');

        $post = BlogPost::query()->sole();
        $this->assertSame('published', $post->status());
        $this->assertTrue($post->published_at->isToday());
    }

    public function test_posts_can_be_scheduled(): void
    {
        $when = now()->addDays(2)->startOfMinute();

        $this->post('/admin/blog-posts', $this->form(['is_published' => '1', 'published_at' => $when->format('Y-m-d\TH:i')]))
            ->assertSessionHas('success', '文章已创建，将在 '.$when->format('Y-m-d H:i').' 自动发布。');

        $post = BlogPost::query()->sole();
        $this->assertSame('scheduled', $post->status());
        $this->assertTrue($post->published_at->equalTo($when));

        $this->get('/admin/blog-posts')->assertSee('定时发布');
    }

    public function test_posts_can_be_edited_and_deleted(): void
    {
        $post = BlogPost::factory()->draft()->create(['title' => 'Old title']);

        $this->get("/admin/blog-posts/{$post->id}/edit")->assertOk()->assertSee('编辑文章：Old title')->assertSee('浏览量');

        $this->put("/admin/blog-posts/{$post->id}", $this->form(['title' => 'New title', 'slug' => 'new-title', 'is_published' => '1']))
            ->assertRedirect("/admin/blog-posts/{$post->id}/edit")
            ->assertSessionHasNoErrors();

        $post->refresh();
        $this->assertSame('New title', $post->title);
        $this->assertSame('new-title', $post->slug);
        $this->assertTrue($post->isPublic());

        $this->delete("/admin/blog-posts/{$post->id}")->assertRedirect('/admin/blog-posts');
        $this->assertModelMissing($post);
    }

    public function test_bulk_delete(): void
    {
        $posts = BlogPost::factory()->count(3)->create();

        $this->post('/admin/blog-posts/bulk-destroy', ['ids' => $posts->take(2)->pluck('id')->all()])
            ->assertRedirect('/admin/blog-posts')
            ->assertSessionHas('success', '已删除 2 篇文章。');

        $this->assertSame(1, BlogPost::query()->count());
    }

    public function test_validation(): void
    {
        BlogPost::factory()->create(['slug' => 'taken']);

        $this->post('/admin/blog-posts', $this->form(['title' => '', 'content' => '']))->assertSessionHasErrors(['title', 'content']);
        $this->post('/admin/blog-posts', $this->form(['slug' => 'taken']))->assertSessionHasErrors('slug');
        $this->post('/admin/blog-posts', $this->form(['blog_category_id' => 999]))->assertSessionHasErrors('blog_category_id');
        $this->post('/admin/blog-posts', $this->form(['cover_image' => '../../.env']))->assertSessionHasErrors('cover_image');
        $this->post('/admin/blog-posts', $this->form(['published_at' => 'not a date']))->assertSessionHasErrors('published_at');
        $this->post('/admin/blog-posts', $this->form(['excerpt' => str_repeat('a', 501)]))->assertSessionHasErrors('excerpt');
    }

    public function test_the_list_can_be_filtered(): void
    {
        $news = BlogCategory::factory()->create(['name' => 'News']);
        BlogPost::factory()->published()->create(['title' => 'Live post', 'blog_category_id' => $news->id]);
        BlogPost::factory()->scheduled()->create(['title' => 'Future post']);
        BlogPost::factory()->draft()->create(['title' => 'Draft post']);

        $this->get('/admin/blog-posts')->assertSee('Live post')->assertSee('Future post')->assertSee('Draft post');
        $this->get('/admin/blog-posts?status=published')->assertSee('Live post')->assertDontSee('Future post')->assertDontSee('Draft post');
        $this->get('/admin/blog-posts?status=scheduled')->assertSee('Future post')->assertDontSee('Live post');
        $this->get('/admin/blog-posts?status=draft')->assertSee('Draft post')->assertDontSee('Live post');
        $this->get("/admin/blog-posts?category={$news->id}")->assertSee('Live post')->assertDontSee('Draft post');
        $this->get('/admin/blog-posts?category=none')->assertSee('Draft post')->assertDontSee('Live post');
        $this->get('/admin/blog-posts?q=Future')->assertSee('Future post')->assertDontSee('Live post');
        $this->get('/admin/blog-posts?sort=views&dir=desc')->assertOk();
    }

    public function test_view_only_access(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['blog_posts.view'])->create(), 'admin');
        $post = BlogPost::factory()->create();

        $this->get('/admin/blog-posts')->assertOk()->assertDontSee('写文章')
            ->assertDontSee('action="'.route('admin.blog-posts.destroy', $post).'"', false);
        $this->get("/admin/blog-posts/{$post->id}/edit")->assertOk()->assertSee('只读')->assertSee('查看文章：');
        $this->get('/admin/blog-posts/create')->assertForbidden();
        $this->post('/admin/blog-posts', $this->form())->assertForbidden();
        $this->put("/admin/blog-posts/{$post->id}", $this->form())->assertForbidden();
        $this->delete("/admin/blog-posts/{$post->id}")->assertForbidden();
        $this->post('/admin/blog-posts/bulk-destroy', ['ids' => [$post->id]])->assertForbidden();

        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');
        $this->get('/admin/blog-posts')->assertForbidden();
    }
}
