<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SeoController extends Controller
{
    public const SITEMAP_CACHE_KEY = 'storefront.sitemap';

    /**
     * Every public page, for search engines. Cached for an hour; a catalog of
     * 2,000 products is far below the 50,000-URL limit of one sitemap file.
     */
    public function sitemap(): Response
    {
        $xml = Cache::remember(self::SITEMAP_CACHE_KEY, now()->addHour(), fn () => view('seo.sitemap', [
            'categories' => Category::query()->active()->get(['slug', 'updated_at']),
            'products' => Product::query()->active()->get(['slug', 'updated_at']),
            'pages' => Page::query()->published()->get(['slug', 'updated_at']),
            'blogCategories' => BlogCategory::query()->active()->get(['slug', 'updated_at']),
            'blogPosts' => BlogPost::query()->published()->latest('published_at')->get(['slug', 'updated_at']),
        ])->render());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * Keeps crawlers out of private and duplicate pages. The admin path is
     * deliberately not listed, because robots.txt is public.
     */
    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow: /cart',
            'Disallow: /checkout',
            'Disallow: /account',
            'Disallow: /orders/',
            'Disallow: /payments/',
            'Disallow: /search',
            '',
            'Sitemap: '.route('sitemap'),
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
