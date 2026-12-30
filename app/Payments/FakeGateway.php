<?php

namespace App\Payments;

use App\Models\Order;

/**
 * Pretend payment for trying the checkout without a Stripe or PayPal
 * account. Never available in production.
 */
class FakeGateway implements PaymentGateway
{
    public function __construct(private PaymentSettings $settings) {}

    public function id(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'Test payment (no money is charged)';
    }

    public function description(): ?string
    {
        return null;
    }

    /**
     * Never in production, whatever the switch says.
     */
    public function isConfigured(): bool
    {
        return ! app()->isProduction();
    }

    /**
     * Switch: 系统设置 → 支付方式, or PAYMENT_FAKE_ENABLED while it was never saved there.
     */
    public function isAvailable(): bool
    {
        return $this->isConfigured() && $this->settings->isEnabled($this->id());
    }

    public function start(Order $order): string
    {
        return route('payments.fake.show', $order);
    }
}
