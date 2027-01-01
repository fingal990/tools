<?php

namespace App\Services\Orders;

/**
 * One line of a staff-created order as typed in 后台开单 → 商品明细. Money in cents.
 * A line with a product takes its variant name from the product and, when the SKU is left empty,
 * its SKU too; a line without one is a free-text line (service, included accessory…) and takes no stock.
 */
final readonly class AdminOrderLine
{
    public function __construct(
        public ?int $productId,
        public ?int $variantId,
        public string $name,
        public ?string $sku,
        public int $unitPrice,
        public int $quantity,
        public ?string $note,
    ) {}

    public function lineTotal(): int
    {
        return $this->unitPrice * $this->quantity;
    }
}
