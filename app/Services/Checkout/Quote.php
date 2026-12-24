<?php

namespace App\Services\Checkout;

use App\Models\Coupon;
use App\Models\TaxRate;
use Illuminate\Support\Collection;

/**
 * Totals for a cart shipped to an address. All amounts are in cents.
 *
 * total = subtotal + shipping - discount + tax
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
        public ?Coupon $coupon = null,
        public int $itemDiscount = 0,
        public int $shippingDiscount = 0,
        public ?string $couponError = null,
    ) {}

    /**
     * Shipping before any free-shipping discount.
     */
    public function shippingTotal(): int
    {
        return $this->shipping?->price ?? 0;
    }

    /**
     * Item and shipping discounts together.
     */
    public function discount(): int
    {
        return $this->itemDiscount + $this->shippingDiscount;
    }

    public function total(): int
    {
        return $this->subtotal + $this->shippingTotal() - $this->discount() + $this->tax;
    }

    public function canShip(): bool
    {
        return $this->shipping !== null;
    }
}
