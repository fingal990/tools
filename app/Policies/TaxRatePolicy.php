<?php

namespace App\Policies;

class TaxRatePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'tax_rates';
    }
}
