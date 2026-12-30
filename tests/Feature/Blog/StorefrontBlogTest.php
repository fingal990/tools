<?php

namespace Tests\Feature\Blog;

use App\Models\Admin;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontBlogTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_blog_lists_only_published_posts(): void
    {
        $guides = BlogCategory::factory()->create(['name' => 'Guides']);
        BlogCategory::factory()->create(['name' => 'Empty Category']);
        $old = BlogPost::factory()->create(['title' => 'Older post', 'published_at' => now()->subDays(5), 'blog_category_id' => $guides->id]);
        $new = BlogPost::factory()->create(['title' => 'Newer post', 'published_at' => now()->subDay()]);
        BlogPost::factory()->scheduled()->create(['title' => 'Future post']);
        BlogPost::factory()->draft()->create(['title' => 'Draft post']);

        $this->get('/blog')
            ->assertOk()
            ->assertSeeInOrder(['Newer post', 'Older post'])
            ->assertDontSee('Future post')
            ->assertDontSee('Draft post')
            ->assertSee(route('blog.category', $guides))
            // 没有已发布文章的分类不显示在标签里
            ->assertDontSee('Empty Category');
    }

    public function test_unpublished_posts_are_not_found(): void
    {
        $scheduled = BlogPost::factory()->scheduled()->create();
        $draft = BlogPost::factory()->draft()->create();

        $this->get("/blog/{$scheduled->slug}")->assertNotFound();
        $this->get("/blog/{$draft->slug}")->assertNotFound();
        $this->get('/blog/no-such-post')->assertNotFound();

        // 已登录的管理员也看不到（预览请在后台）
        $this->actingAs(Admin::factory()->create(), 'admin')->get("/blog/{$draft->slug}")->assertNotFound();
    }

    public function test_a_post_page_shows_the_article(): void
    {
        $category = BlogCategory::factory()->create(['name' => 'Guides']);
        $post = BlogPost::factory()->create([
            'title' => 'Choosing strips',
            'content' => '<h2>Brightness</h2><p>Pick 1000 lumens.</p><script>alert(1)</script>',
            'meta_description' => 'Meta text for search',
            'cover_image' => 'media/blog/cover.jpg',
            'blog_category_id' => $category->id,
        ]);

        $this->get("/blog/{$post->slug}")
            ->assertOk()
            ->assertSee('<h1', false)
            ->assertSee('Choosing strips')
            ->assertSee('<h2>Brightness</h2>', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('<meta name="description" content="Meta text for search">', false)
            ->assertSee('property="og:image"', false)
            ->assertSee('media/blog/cover.jpg')
            ->assertSee('<meta property="og:type" content="article">', false)
            ->assertSee(route('blog.category', $category));
    }

    public function test_category_pages(): void
    {
        $guides = BlogCategory::factory()->create(['name' => 'Guides', 'description' => 'How-to articles']);
        $hidden = BlogCategory::factory()->inactive()->create();
        BlogPost::factory()->create(['title' => 'In guides', 'blog_category_id' => $guides->id]);
        BlogPost::factory()->create(['title' => 'Elsewhere']);
        $hiddenPost = BlogPost::factory()->create(['title' => 'In hidden', 'blog_category_id' => $hidden->id]);

        $this->get("/blog/category/{$guides->slug}")
            ->assertOk()
            ->assertSee('How-to articles')
            ->assertSee('In guides')
            ->assertDontSee('Elsewhere');

        $this->get("/blog/category/{$hidden->slug}")->assertNotFound();
        // 停用分类下的文章本身仍然能打开，只是不链接到分类
        $this->get("/blog/{$hiddenPost->slug}")->assertOk()->assertDontSee(route('blog.category', $hidden));
    }

    public function test_chinese_visitors_see_chinese_with_english_fallback(): void
    {
        $translated = BlogPost::factory()->create(['title' => 'English title', 'title_zh' => '中文标题', 'content' => '<p>English body</p>', 'content_zh' => '<p>中文正文</p>']);
        $englishOnly = BlogPost::factory()->create(['title' => 'Only English', 'content' => '<p>Only English body</p>']);

        $this->enableChineseStorefront()->withSession(['locale' => 'zh_CN']);

        $this->get('/blog')->assertSee('博客')->assertSee('中文标题')->assertSee('Only English')->assertSee('阅读全文');
        $this->get("/blog/{$translated->slug}")->assertSee('中文正文')->assertDontSee('English body')->assertSee('返回博客');
        $this->get("/blog/{$englishOnly->slug}")->assertSee('Only English body');
    }

    public function test_the_header_links_to_the_blog(): void
    {
        $this->get('/')->assertOk()->assertSee('href="'.route('blog.index').'"', false);
    }

    public function test_the_blog_is_paginated(): void
    {
        BlogPost::factory()->count(13)->create();

        $this->get('/blog')->assertOk()->assertSee('?page=2', false);
        $this->get('/blog?page=2')->assertOk();
    }

    public function test_the_sitemap_lists_published_posts(): void
    {
        $category = BlogCategory::factory()->create(['slug' => 'guides']);
        $published = BlogPost::factory()->create(['slug' => 'live-post']);
        BlogPost::factory()->draft()->create(['slug' => 'secret-draft']);
        BlogPost::factory()->scheduled()->create(['slug' => 'future-post']);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee(route('blog.index'))
            ->assertSee(route('blog.category', $category))
            ->assertSee(route('blog.show', $published))
            ->assertDontSee('secret-draft')
            ->assertDontSee('future-post');
    }
}
