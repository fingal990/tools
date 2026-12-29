<?php

namespace Tests\Feature\Blog;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlogModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_posts_have_three_states(): void
    {
        $draft = BlogPost::factory()->draft()->create();
        $scheduled = BlogPost::factory()->scheduled()->create();
        $published = BlogPost::factory()->published()->create();

        $this->assertSame([$published->id], BlogPost::query()->published()->pluck('id')->all());
        $this->assertSame([$scheduled->id], BlogPost::query()->scheduled()->pluck('id')->all());
        $this->assertSame([$draft->id], BlogPost::query()->drafts()->pluck('id')->all());

        $this->assertSame('draft', $draft->status());
        $this->assertSame('scheduled', $scheduled->status());
        $this->assertSame('定时发布', $scheduled->statusLabel());
        $this->assertSame('published', $published->status());
        $this->assertTrue($published->isPublic());
    }

    public function test_publishing_without_a_date_means_now(): void
    {
        $post = BlogPost::factory()->create(['is_published' => true, 'published_at' => null]);

        $this->assertNotNull($post->published_at);
        $this->assertTrue(BlogPost::query()->published()->whereKey($post->id)->exists());
        $this->assertNull(BlogPost::factory()->draft()->create()->published_at);
    }

    public function test_scheduled_posts_go_public_when_their_time_comes(): void
    {
        $post = BlogPost::factory()->create(['is_published' => true, 'published_at' => now()->addHour()]);

        $this->assertFalse(BlogPost::query()->published()->whereKey($post->id)->exists());

        $this->travel(61)->minutes();

        $this->assertTrue(BlogPost::query()->published()->whereKey($post->id)->exists());
        $this->assertSame('published', $post->fresh()->status());
    }

    public function test_slugs_are_generated_and_unique(): void
    {
        $first = BlogPost::factory()->create(['title' => 'Choosing LED Strips']);
        $second = BlogPost::factory()->create(['title' => 'Choosing LED Strips']);
        $category = BlogCategory::factory()->create(['name' => 'Buying Guides']);

        $this->assertSame('choosing-led-strips', $first->slug);
        $this->assertSame('choosing-led-strips-2', $second->slug);
        $this->assertSame('buying-guides', $category->slug);
    }

    public function test_deleting_a_category_keeps_its_posts(): void
    {
        $category = BlogCategory::factory()->create();
        $post = BlogPost::factory()->create(['blog_category_id' => $category->id]);

        $category->delete();

        $this->assertNull($post->fresh()->blog_category_id);
    }

    public function test_the_summary_falls_back_to_the_content(): void
    {
        $post = BlogPost::factory()->make(['excerpt' => null, 'content' => '<p>Hello <strong>bright</strong>&nbsp;world</p>']);

        $this->assertSame('Hello bright world', $post->summary());

        app()->setLocale('zh_CN');
        $post->excerpt_zh = '中文摘要';
        $this->assertSame('中文摘要', $post->summary());
    }

    public function test_blog_permissions_are_in_the_catalogue(): void
    {
        $content = collect(AdminPermission::groups())->firstWhere('title', '内容管理');
        $modules = collect($content['modules'])->pluck('label', 'key');

        $this->assertSame('博客文章', $modules['blog_posts']);
        $this->assertSame('博客分类', $modules['blog_categories']);

        $manager = RolePreset::Manager->role();
        $this->assertTrue($manager->allows(AdminPermission::BlogPostsDelete));
        $this->assertTrue($manager->allows(AdminPermission::BlogCategoriesCreate));
        $this->assertFalse(RolePreset::Catalog->role()->allows(AdminPermission::BlogPostsView));
    }
}
