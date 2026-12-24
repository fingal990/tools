<?php

namespace App\Support;

use Illuminate\Support\Number;

/**
 * Amounts are stored as integer minor units (cents) to avoid float rounding.
 */
final class Money
{
    public static function format(?int $cents): string
    {
        return Number::currency(($cents ?? 0) / 100, in: config('shop.currency'), locale: config('app.locale'));
    }

    /**
     * Convert a decimal amount typed in a form (e.g. "19.99") to cents.
     */
    public static function toCents(float|int|string|null $amount): ?int
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        // Round to 2 decimals first so float noise (0.285 * 100 = 28.4999…) cannot drop a cent.
        return (int) round(round((float) $amount, 2) * 100);
    }

    public static function fromCents(?int $cents): ?float
    {
        return $cents === null ? null : $cents / 100;
    }
}
