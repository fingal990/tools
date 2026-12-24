<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\User;
use App\Services\CartService;
use App\Support\StoreSettings;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(StoreSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->make(StoreSettings::class)->applyToConfig();

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(8)->letters()->numbers()->uncompromised()
            : Password::min(8));

        // Keep what a guest put in the cart when they sign in.
        Event::listen(function (Login $event): void {
            if ($event->guard === 'web' && $event->user instanceof User) {
                app(CartService::class)->mergeGuestCartInto($event->user);
            }
        });

        View::composer('components.layouts.storefront', function ($view): void {
            $view->with('cartCount', app(CartService::class)->count());
            $view->with('store', app(StoreSettings::class));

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
