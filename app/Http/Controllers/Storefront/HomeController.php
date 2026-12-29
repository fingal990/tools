<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\BlogPost;
use App\Models\Product;
use App\Models\ProjectCase;
use App\Support\RecentlyViewed;
use App\Support\SiteLayout;
use App\Support\StoreSettings;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(StoreSettings $store, SiteLayout $layout): View
    {
        $base = Product::query()->active()->with('variants');
        // Sections switched off in 店铺设置 → 首页装修 are not queried at all.
        $shows = fn (string $section) => $layout->showsSection($section);

        $hero = $layout->homeHero();

        if ($hero['button_link'] === '#new-arrivals' && ! $shows('new')) {
            $hero['button_link'] = route('products.index');
        }

        return view('storefront.home', [
            'banners' => Banner::query()->showing()->get(),
            'hero' => $hero,
            'features' => $layout->features(),
            'featured' => $shows('featured') ? (clone $base)->where('is_featured', true)->latest()->limit(8)->get() : collect(),
            'newArrivals' => $shows('new') ? (clone $base)->latest()->limit(8)->get() : collect(),
            'showsNew' => $shows('new'),
            'recent' => $shows('recent') ? app(RecentlyViewed::class)->products(4) : collect(),
            'projects' => $shows('projects') ? ProjectCase::query()->active()->where('is_featured', true)->ordered()->limit(3)->get() : collect(),
            'latestPosts' => $shows('blog') ? BlogPost::query()->published()->with('category')->latest('published_at')->latest('id')->limit(3)->get() : collect(),
            'seo' => [
                'title' => $store->get('home_meta_title'),
                'keywords' => $store->get('home_meta_keywords'),
                'description' => $store->get('home_meta_description'),
            ],
            'organization' => array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => config('app.name'),
                'url' => route('home'),
                'logo' => $layout->logoUrl() ?? ($store->get('quote_logo') ? Storage::disk('public')->url($store->get('quote_logo')) : null),
                'email' => $store->get('contact_email'),
                'telephone' => $store->get('phone'),
                'address' => $store->get('address'),
            ]),
        ]);
    }
}
