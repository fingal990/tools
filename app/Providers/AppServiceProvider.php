<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProjectCase;
use App\Models\User;
use App\Payments\PaymentSettings;
use App\Services\CartService;
use App\Support\Analytics;
use App\Support\CompareList;
use App\Support\Currencies;
use App\Support\MainMenu;
use App\Support\SiteLayout;
use App\Support\StoreSettings;
use Illuminate\Auth\Events\Login;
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
        $this->app->singleton(PaymentSettings::class);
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
        // Payment keys saved in 系统设置 → 支付方式 (encrypted) win over .env.
        $this->app->make(PaymentSettings::class)->apply();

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
            $view->with('compareCount', app(CompareList::class)->count());
            $view->with('store', app(StoreSettings::class));
            $view->with('currencies', app(Currencies::class));
            $view->with('analytics', app(Analytics::class));

            $view->with('footerColumns', Page::menus()['footer']);
            $view->with('layout', app(SiteLayout::class));
            // 主导航：内容管理 → 导航菜单（最多三级）
            $view->with('mainMenu', app(MainMenu::class)->tree());
        });

        // 菜单指向的内容改了（下架、改名、删除）时，重新生成前台菜单。
        foreach ([MenuItem::class, Category::class, Page::class, Product::class, ProjectCase::class] as $model) {
            $model::saved(fn () => MainMenu::flush());
            $model::deleted(fn () => MainMenu::flush());
        }
    }
}
