<?php

namespace App\Support\Stats;

/**
 * Device type and browser family from the User-Agent. Deliberately coarse: enough for
 * "phones vs. computers" and "which browsers to test", nothing that identifies a person.
 */
final class DeviceDetector
{
    public const DEVICES = ['desktop', 'mobile', 'tablet'];

    public static function device(?string $userAgent): string
    {
        $agent = (string) $userAgent;

        if (preg_match('/ipad|tablet|kindle|silk|playbook/i', $agent)
            || (preg_match('/android/i', $agent) && ! preg_match('/mobile/i', $agent))) {
            return 'tablet';
        }

        if (preg_match('/mobi|iphone|ipod|android|windows phone|blackberry|opera mini/i', $agent)) {
            return 'mobile';
        }

        return 'desktop';
    }

    public static function browser(?string $userAgent): string
    {
        $agent = (string) $userAgent;

        return match (true) {
            (bool) preg_match('/micromessenger/i', $agent) => 'WeChat',
            (bool) preg_match('/edg(e|a|ios)?\//i', $agent) => 'Edge',
            (bool) preg_match('/opr\/|opera/i', $agent) => 'Opera',
            (bool) preg_match('/samsungbrowser/i', $agent) => 'Samsung',
            (bool) preg_match('/firefox|fxios/i', $agent) => 'Firefox',
            (bool) preg_match('/chrome|crios|chromium/i', $agent) => 'Chrome',
            (bool) preg_match('/safari/i', $agent) => 'Safari',
            default => 'Other',
        };
    }
}
