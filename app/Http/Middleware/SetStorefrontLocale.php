<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetStorefrontLocale
{
    public const SUPPORTED_LOCALES = ['en', 'zh_CN'];

    public function handle(Request $request, Closure $next): Response
    {
        $adminPath = trim((string) config('shop.admin_path', 'admin'), '/');

        if ($request->is($adminPath, "{$adminPath}/*", 'livewire-*', 'filament/*')) {
            return $next($request);
        }

        $locale = $request->session()->get('locale');

        if (is_string($locale) && in_array($locale, self::SUPPORTED_LOCALES, true)) {
            App::setLocale($locale);
        }

        return $next($request);
    }
}
