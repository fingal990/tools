<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $base = Product::query()->active()->with('variants');

        return view('storefront.home', [
            'featured' => (clone $base)->where('is_featured', true)->latest()->limit(8)->get(),
            'newArrivals' => (clone $base)->latest()->limit(8)->get(),
        ]);
    }
}
