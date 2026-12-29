<?php

namespace App\Http\Middleware;

use App\Support\Locales;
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

        if ($request->is($adminPath, "{$adminPath}/*")) {
            return $next($request);
        }

        $locale = $request->session()->get('locale');

        // Only languages switched on in config('shop.storefront_locales').
        if (is_string($locale) && Locales::isEnabled($locale)) {
            App::setLocale($locale);
        }

        return $next($request);
    }
}
