<?php

namespace App\Services\Checkout;

use App\Models\TaxRate;
use Illuminate\Support\Collection;

/**
 * Totals for a cart shipped to an address. All amounts are in cents.
 */
final readonly class Quote
{
    /**
     * @param  Collection<int, ShippingOption>  $shippingOptions
     */
    public function __construct(
        public int $subtotal,
        public int $weight,
        public Collection $shippingOptions,
        public ?ShippingOption $shipping,
        public ?TaxRate $taxRate,
        public int $tax,
    ) {}

    public function shippingTotal(): int
    {
        return $this->shipping?->price ?? 0;
    }

    public function total(): int
    {
        return $this->subtotal + $this->shippingTotal() + $this->tax;
    }

    public function canShip(): bool
    {
        return $this->shipping !== null;
    }
}
