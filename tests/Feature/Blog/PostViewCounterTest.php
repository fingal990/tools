<?php

namespace Tests\Feature\Blog;

use App\Models\Admin;
use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PostViewCounterTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';

    private function visit(BlogPost $post, string $ip = '203.0.113.10', ?string $agent = self::BROWSER): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $agent ?? ''])->get("/blog/{$post->slug}");
    }

    public function test_a_visitor_counts_once_per_day(): void
    {
        $post = BlogPost::factory()->create();

        $this->visit($post)->assertOk()->assertSee('>1 view<', false);
        $this->visit($post)->assertOk()->assertSee('>1 view<', false);
        $this->assertSame(1, $post->fresh()->view_count);

        $this->travel(25)->hours();
        $this->visit($post)->assertSee('2 views');
        $this->assertSame(2, $post->fresh()->view_count);
    }

    public function test_different_visitors_count_separately(): void
    {
        $post = BlogPost::factory()->create();

        $this->visit($post, '203.0.113.10');
        $this->visit($post, '203.0.113.11');
        $this->visit($post, '203.0.113.10', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0 Safari/537.36');

        $this->assertSame(3, $post->fresh()->view_count);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function robots(): iterable
    {
        yield 'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'];
        yield 'Bingbot' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'];
        yield 'Facebook preview' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'];
        yield 'curl' => ['curl/8.4.0'];
        yield 'empty' => [null];
    }

    #[DataProvider('robots')]
    public function test_robots_are_not_counted(?string $agent): void
    {
        $post = BlogPost::factory()->create();

        $this->visit($post, agent: $agent)->assertOk();

        $this->assertSame(0, $post->fresh()->view_count);
    }

    public function test_signed_in_admins_are_not_counted(): void
    {
        $post = BlogPost::factory()->create();

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->visit($post)->assertOk()->assertSee('0 views');

        $this->assertSame(0, $post->fresh()->view_count);
    }

    public function test_counting_does_not_touch_updated_at(): void
    {
        $post = BlogPost::factory()->create();
        $post->forceFill(['updated_at' => now()->subWeek()])->saveQuietly();
        $before = $post->fresh()->updated_at;

        $this->visit($post);

        $post->refresh();
        $this->assertSame(1, $post->view_count);
        $this->assertTrue($post->updated_at->equalTo($before));
    }

    public function test_views_are_shown_in_chinese_and_in_the_admin(): void
    {
        $post = BlogPost::factory()->create(['title' => 'Counted post']);
        $post->forceFill(['view_count' => 1234])->saveQuietly();

        $this->enableChineseStorefront()->withSession(['locale' => 'zh_CN'])->get('/blog')->assertSee('阅读 1,234 次');

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->get('/admin/blog-posts')->assertSee('1,234');
        $this->get("/admin/blog-posts/{$post->id}/edit")->assertSee('1,234');
        $this->get('/admin/blog-posts?sort=views&dir=desc')->assertOk()->assertSee('Counted post');
    }
}
