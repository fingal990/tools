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

    public function isAvailable(): bool;

    /**
     * Starts a payment for the order and returns the URL to send the customer to.
     *
     * @throws PaymentException when the provider cannot be reached.
     */
    public function start(Order $order): string;
}
