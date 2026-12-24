<?php

namespace App\Services\Checkout;

use App\Models\ShippingMethod;

final readonly class ShippingOption
{
    public function __construct(
        public ShippingMethod $method,
        public int $price,
    ) {}
}
