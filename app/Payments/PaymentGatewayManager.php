<?php

namespace App\Payments;

class PaymentGatewayManager
{
    /**
     * @var list<PaymentGateway>
     */
    private array $gateways;

    public function __construct(StripeGateway $stripe, PayPalGateway $paypal, BankTransferGateway $bankTransfer, FakeGateway $fake)
    {
        $this->gateways = [$stripe, $paypal, $bankTransfer, $fake];
    }

    /**
     * Gateways shown to customers (configured and switched on), keyed by ID.
     *
     * @return array<string, PaymentGateway>
     */
    public function available(): array
    {
        $available = [];

        foreach ($this->gateways as $gateway) {
            if ($gateway->isAvailable()) {
                $available[$gateway->id()] = $gateway;
            }
        }

        return $available;
    }

    public function get(string $id): ?PaymentGateway
    {
        return $this->available()[$id] ?? null;
    }

    /**
     * Every gateway, switched on or not (admin pages).
     *
     * @return array<string, PaymentGateway>
     */
    public function all(): array
    {
        $all = [];

        foreach ($this->gateways as $gateway) {
            $all[$gateway->id()] = $gateway;
        }

        return $all;
    }
}
