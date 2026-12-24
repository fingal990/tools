<?php

namespace App\Services\Checkout;

use App\Models\TaxRate;

class TaxCalculator
{
    /**
     * A rate for the exact state wins over the country-wide rate.
     */
    public function rateFor(string $countryCode, ?string $state): ?TaxRate
    {
        $rates = TaxRate::query()->where('country_code', $countryCode)->get();
        $state = trim((string) $state);

        if ($state !== '') {
            $stateRate = $rates->first(
                fn (TaxRate $rate) => $rate->state !== null && strcasecmp(trim($rate->state), $state) === 0,
            );

            if ($stateRate) {
                return $stateRate;
            }
        }

        return $rates->first(fn (TaxRate $rate) => $rate->state === null);
    }
}
