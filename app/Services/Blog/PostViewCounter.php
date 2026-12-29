<?php

namespace App\Services\Blog;

use App\Models\BlogPost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * 文章浏览量：同一访客（IP + 浏览器）24 小时内只算一次。
 * 不计：已登录的后台管理员、没有 User-Agent 或像爬虫的请求、未公开的文章。
 */
class PostViewCounter
{
    public const WINDOW_HOURS = 24;

    private const BOT_PATTERN = '/bot|crawl|spider|slurp|facebookexternalhit|embedly|preview|headless|lighthouse|pingdom|monitor|curl|wget|python-requests|httpclient|scrapy|feedfetcher|mediapartners/i';

    /**
     * @return bool 这次是否计入
     */
    public function record(BlogPost $post, Request $request): bool
    {
        if (! $this->countable($post, $request)) {
            return false;
        }

        $visitor = sha1($request->ip().'|'.$request->userAgent());

        // add() 只在键不存在时写入，所以并发的重复请求也只会成功一次
        if (! Cache::add("blog-view:{$post->id}:{$visitor}", 1, now()->addHours(self::WINDOW_HOURS))) {
            return false;
        }

        // 直接改数据库，不触发模型事件，也不改 updated_at（sitemap 的修改时间不受浏览影响）
        BlogPost::query()->whereKey($post->id)->toBase()->increment('view_count');
        $post->view_count = (int) $post->view_count + 1;
        $post->syncOriginalAttribute('view_count');

        return true;
    }

    private function countable(BlogPost $post, Request $request): bool
    {
        $agent = trim((string) $request->userAgent());

        return $post->isPublic()
            && $agent !== ''
            && ! preg_match(self::BOT_PATTERN, $agent)
            && ! auth('admin')->check();
    }
}
