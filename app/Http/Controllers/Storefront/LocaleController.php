<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetStorefrontLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $locale = (string) $request->input('locale', 'en');

        if (in_array($locale, SetStorefrontLocale::SUPPORTED_LOCALES, true)) {
            $request->session()->put('locale', $locale);
        }

        return back();
    }
}
