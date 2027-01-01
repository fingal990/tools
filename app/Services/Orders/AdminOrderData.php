<?php

namespace App\Services\Orders;

/**
 * A staff-created order as submitted (Admin\OrderRequest::orderData()). Money in cents. Totals are always
 * computed here from the lines and the charges typed in the form, never taken from the browser.
 */
final readonly class AdminOrderData
{
    /**
     * @param  array<string, string|null>  $address  CheckoutService::ADDRESS_FIELDS
     * @param  list<AdminOrderLine>  $lines
     * @param  int|null  $deposit  null: no deposit, the whole total is due at once
     */
    public function __construct(
        public string $email,
        public string $customerName,
        public ?string $company,
        public ?string $phone,
        public array $address,
        public array $lines,
        public string $shippingMethodName,
        public int $shipping,
        public int $discount,
        public int $tax,
        public ?int $deposit,
        public ?string $paymentTerms,
        public ?int $quoteId = null,
    ) {}

    public function subtotal(): int
    {
        return array_sum(array_map(fn (AdminOrderLine $line) => $line->lineTotal(), $this->lines));
    }

    public function total(): int
    {
        return $this->subtotal() - $this->discount + $this->shipping + $this->tax;
    }

    /**
     * The deposit to store: null when there is none or it covers the whole total (then the order is paid in one go).
     */
    public function depositAmount(): ?int
    {
        return $this->deposit !== null && $this->deposit > 0 && $this->deposit < $this->total() ? $this->deposit : null;
    }
}
