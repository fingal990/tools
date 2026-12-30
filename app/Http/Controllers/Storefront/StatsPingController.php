<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Support\Stats\StatsRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * 工作台 → 访问统计: an open storefront page reports once a minute that the visitor is still
 * there, so "online now" and visits do not end while someone reads a long page. Only updates
 * the visitor's last activity; nothing is counted.
 */
class StatsPingController extends Controller
{
    public function __invoke(Request $request, StatsRecorder $stats): Response
    {
        $stats->touch($request);

        return response()->noContent();
    }
}
