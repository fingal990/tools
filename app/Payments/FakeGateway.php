<?php

namespace App\Payments;

use App\Models\Order;

/**
 * Pretend payment for trying the checkout without a Stripe or PayPal
 * account. Never available in production.
 */
class FakeGateway implements PaymentGateway
{
    public function id(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'Test payment (no money is charged)';
    }

    public function isAvailable(): bool
    {
        return config('payments.fake') && ! app()->isProduction();
    }

    public function start(Order $order): string
    {
        return route('payments.fake.show', $order);
    }
}
