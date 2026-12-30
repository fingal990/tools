<?php

namespace Tests\Feature\Blog;

use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeLatestPostsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_shows_the_three_latest_posts(): void
    {
        foreach (range(1, 4) as $day) {
            BlogPost::factory()->create(['title' => "Post {$day} days ago", 'published_at' => now()->subDays($day)]);
        }
        BlogPost::factory()->scheduled()->create(['title' => 'Future post']);
        BlogPost::factory()->draft()->create(['title' => 'Draft post']);

        $this->get('/')
            ->assertOk()
            ->assertSee('From the blog')
            ->assertSeeInOrder(['Post 1 days ago', 'Post 2 days ago', 'Post 3 days ago'])
            ->assertDontSee('Post 4 days ago')
            ->assertDontSee('Future post')
            ->assertDontSee('Draft post')
            ->assertSee('href="'.route('blog.index').'"', false);

        $this->enableChineseStorefront()->withSession(['locale' => 'zh_CN'])->get('/')->assertSee('最新文章')->assertSee('查看全部');
    }

    public function test_the_section_is_hidden_without_posts(): void
    {
        BlogPost::factory()->draft()->create();

        $this->get('/')->assertOk()->assertDontSee('From the blog')->assertDontSee('id="latest-posts"', false);
    }
}
