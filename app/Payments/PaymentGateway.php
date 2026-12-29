<?php

namespace App\Payments;

use App\Models\Order;

interface PaymentGateway
{
    /**
     * Stored on orders and payments, e.g. "stripe".
     */
    public function id(): string;

    /**
     * Shown to customers at checkout.
     */
    public function label(): string;

    /**
     * One line under the label at checkout, or null.
     */
    public function description(): ?string;

    /**
     * Has what it needs to take payments (keys, bank details), whether or not it is switched on.
     */
    public function isConfigured(): bool;

    /**
     * Shown to customers: configured and switched on in 系统设置 → 支付方式.
     */
    public function isAvailable(): bool;

    /**
     * Starts a payment for the order and returns the URL to send the customer to.
     *
     * @throws PaymentException when the provider cannot be reached.
     */
    public function start(Order $order): string;
}
