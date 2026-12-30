<?php

namespace App\Support\Stats;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/**
 * Anonymous visitor number: a hash of IP + browser with a secret salt that changes every
 * statistics day. The IP itself is never stored and no cookie is set, so the same person on
 * two days counts as two visitors.
 */
final class VisitorId
{
    public static function for(Request $request, ?CarbonInterface $at = null): string
    {
        $salt = hash_hmac('sha256', 'stats-visitor|'.Stats::day($at), (string) config('app.key'));

        return substr(hash('sha256', $salt.'|'.$request->ip().'|'.$request->userAgent()), 0, 32);
    }
}
