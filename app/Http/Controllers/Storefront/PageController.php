<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PageController extends Controller
{
    public function show(Page $page): View
    {
        abort_unless($page->is_published, 404);

        return view('storefront.page', [
            'page' => $page,
            'content' => Str::sanitizeHtml((string) ($page->localized('content') ?? '')),
        ]);
    }
}
