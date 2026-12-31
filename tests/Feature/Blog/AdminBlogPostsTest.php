<?php

namespace Tests\Feature\Blog;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function statuses(): iterable
    {
        yield 'draft' => ['draft', '草稿', false];
        yield 'scheduled' => ['scheduled', '定时发布', false];
        yield 'published' => ['published', '已发布', true];
    }

    #[DataProvider('statuses')]
    public function test_the_edit_page_shows_the_status_and_links_to_the_storefront_only_when_public(string $state, string $label, bool $public): void
    {
        $post = BlogPost::factory()->{$state}()->create();
        $storefrontUrl = route('blog.show', $post);

        $response = $this->get("/admin/blog-posts/{$post->id}/edit")->assertOk()->assertSee('>'.$label.'</span>', false);

        $public ? $response->assertSee('href="'.$storefrontUrl.'"', false) : $response->assertDontSee($storefrontUrl, false);
        $this->get($storefrontUrl)->assertStatus($public ? 200 : 404);
    }

    public function test_the_edit_page_shows_views_and_the_last_change(): void
    {
        $post = BlogPost::factory()->draft()->create();
        $post->forceFill(['view_count' => 1234, 'updated_at' => '2026-03-04 05:06:00'])->saveQuietly();

        $this->get("/admin/blog-posts/{$post->id}/edit")->assertOk()
            ->assertSeeInOrder(['>数据</h2>', '浏览量', '1,234', '最后修改', '2026-03-04 05:06'], false);
    }

    public function test_with_the_chinese_storefront_excerpt_content_and_seo_switch_between_english_and_chinese(): void
    {
        $post = BlogPost::factory()->create(['title_zh' => '如何选择灯带', 'excerpt_zh' => '一篇短指南', 'content_zh' => '<p>先看亮度。</p>', 'meta_title_zh' => '灯带选购']);
        $this->enableChineseStorefront();

        $html = $this->get("/admin/blog-posts/{$post->id}/edit")->assertOk()->getContent();

        // 「摘要和正文」和「搜索引擎优化」各一组切换，默认打开 English
        $this->assertSame(2, preg_match_all('/<button type="button" aria-pressed="true"[^>]*>English<\/button>\s*<button type="button" aria-pressed="false"[^>]*>中文<\/button>/', $html));
        $this->assertSame(0, preg_match_all('/data-lang-pane="zh"[^>]*\bhidden\b/', $html));
        $this->assertStringContainsString('value="如何选择灯带"', $html);
        $this->assertStringContainsString('一篇短指南', $html);
        $this->assertStringContainsString('先看亮度。', $html);
        $this->assertStringContainsString('value="灯带选购"', $html);
    }

    public function test_after_a_failed_save_the_card_with_the_chinese_error_opens_chinese(): void
    {
        $post = BlogPost::factory()->create();
        $this->enableChineseStorefront();
        $editUrl = "/admin/blog-posts/{$post->id}/edit";

        // 不在这里用 assertSessionHasErrors：调用它以后，下一个页面就读不到闪存的错误了
        $this->from($editUrl)->put("/admin/blog-posts/{$post->id}", $this->form(['excerpt_zh' => str_repeat('长', 501)]))->assertRedirect($editUrl);

        $html = $this->get($editUrl)->assertOk()->assertSee('中文摘要不能超过 500 个字符')->getContent();

        // 摘要和正文打开中文，搜索引擎优化还是 English
        preg_match_all('/data-lang-tab="(en|zh)"/', $html, $tabs);
        $this->assertSame(['zh', 'en'], $tabs[1]);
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
