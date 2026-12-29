<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Page;
use App\Models\User;
use App\Services\CartService;
use App\Support\Analytics;
use App\Support\Currencies;
use App\Support\StoreSettings;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(StoreSettings::class);
        $this->app->scoped(Currencies::class);
        $this->app->scoped(Analytics::class);

        // Rich text (product descriptions, pages) is filtered before it is shown.
        // Same rules the Filament panel used, so existing content renders the same.
        $this->app->singleton(HtmlSanitizerInterface::class, fn (): HtmlSanitizer => new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowRelativeLinks()
                ->allowRelativeMedias()
                ->dropAttribute('id', '*')
                ->allowAttribute('class', allowedElements: '*')
                ->allowAttribute('data-color', allowedElements: '*')
                ->allowAttribute('data-cols', allowedElements: '*')
                ->allowAttribute('data-col-span', allowedElements: '*')
                ->allowAttribute('data-from-breakpoint', allowedElements: '*')
                ->allowAttribute('data-id', allowedElements: '*')
                ->allowAttribute('data-type', allowedElements: '*')
                ->allowAttribute('style', allowedElements: '*')
                ->allowAttribute('width', allowedElements: 'img')
                ->allowAttribute('height', allowedElements: 'img')
                ->withMaxInputLength(500000),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Links, redirects and asset URLs always use https:// on the live site.
        URL::forceHttps($this->app->isProduction());

        $this->app->make(StoreSettings::class)->applyToConfig();

        Str::macro('sanitizeHtml', fn (string $html): string => app(HtmlSanitizerInterface::class)->sanitize($html));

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
            $view->with('currencies', app(Currencies::class));
            $view->with('analytics', app(Analytics::class));

            $view->with('footerPages', Cache::remember(
                Page::FOOTER_CACHE_KEY,
                now()->addHour(),
                fn () => Page::query()->published()->where('show_in_footer', true)->orderBy('sort_order')->orderBy('title')->get(['id', 'title', 'title_zh', 'slug']),
            ));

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
