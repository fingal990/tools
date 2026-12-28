<?php

use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetStorefrontLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Storefront customers. The admin panel handles its own redirects.
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('account.index'));

        // Payment providers cannot send a CSRF token; webhooks are verified by signature.
        $middleware->preventRequestForgery(except: ['webhooks/*']);

        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [SetStorefrontLocale::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
