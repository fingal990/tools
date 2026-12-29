<?php

use App\Http\Middleware\EnsureCustomerIsActive;
use App\Http\Middleware\RecordVisit;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetAdminLocale;
use App\Http\Middleware\SetStorefrontLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Back office at /{ADMIN_PATH}, route names admin.*
            Route::middleware(['web', SetAdminLocale::class])
                ->prefix(trim((string) config('shop.admin_path', 'admin'), '/'))
                ->name('admin.')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Admin pages send guests to the admin login, everything else to the customer login.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->routeIs('admin.*') ? route('admin.login') : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->routeIs('admin.*') ? route('admin.dashboard') : route('account.index'));

        // Payment providers cannot send a CSRF token; webhooks are verified by signature.
        $middleware->preventRequestForgery(except: ['webhooks/*']);

        $middleware->append(SecurityHeaders::class);
        // RecordVisit writes 报表 → 访问统计 after the response has been sent.
        $middleware->web(append: [SetStorefrontLocale::class, EnsureCustomerIsActive::class, RecordVisit::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Payment keys typed in 系统设置 → 支付方式 are never kept in the session after a validation error.
        $exceptions->dontFlash(['stripe.secret_key', 'stripe.webhook_secret', 'stripe.current_password', 'paypal.client_id', 'paypal.client_secret', 'paypal.current_password', 'maxmind_license_key']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
