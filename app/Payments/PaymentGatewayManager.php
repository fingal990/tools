<?php

namespace App\Payments;

class PaymentGatewayManager
{
    /**
     * @var list<PaymentGateway>
     */
    private array $gateways;

    public function __construct(StripeGateway $stripe, PayPalGateway $paypal, FakeGateway $fake)
    {
        $this->gateways = [$stripe, $paypal, $fake];
    }

    /**
     * Configured gateways, keyed by ID.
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
}
