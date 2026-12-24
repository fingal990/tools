<?php

namespace App\Providers;

use App\Models\Category;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('components.layouts.storefront', function ($view): void {
            $view->with('navCategories', Cache::remember(
                Category::NAV_CACHE_KEY,
                now()->addHour(),
                fn () => Category::query()
                    ->active()
                    ->whereNull('parent_id')
                    ->with(['children' => fn ($q) => $q->active()])
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get(),
            ));
        });
    }
}
