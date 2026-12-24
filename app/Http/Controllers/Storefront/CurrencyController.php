<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Support\Currencies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CurrencyController extends Controller
{
    public function __invoke(Request $request, Currencies $currencies): RedirectResponse
    {
        $currencies->choose($request->string('currency')->toString());

        return back();
    }
}
