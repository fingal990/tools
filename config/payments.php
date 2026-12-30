<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Stripe
    |--------------------------------------------------------------------------
    |
    | Cards, Apple Pay and Google Pay through Stripe Checkout. Shown once the
    | secret key is set. Use sk_test_... keys until the store goes live.
    | Keys and the on/off switch can also be set in the admin (系统设置 →
    | 支付方式, stored encrypted); those win over the values below.
    | Webhook endpoint: https://your-domain.com/webhooks/stripe
    | Events: checkout.session.completed, checkout.session.async_payment_succeeded
    |
    */

    'stripe' => [
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | PayPal
    |--------------------------------------------------------------------------
    |
    | PayPal Checkout (Orders v2 API). Shown once both credentials are set
    | (here or in 系统设置 → 支付方式).
    | Mode "sandbox" uses PayPal's test environment, "live" takes real money.
    |
    */

    'paypal' => [
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
        'mode' => env('PAYPAL_MODE', 'sandbox'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Test Payment
    |--------------------------------------------------------------------------
    |
    | A pretend gateway for trying the checkout without Stripe or PayPal
    | accounts. It never works when APP_ENV=production. Once switched in
    | 系统设置 → 支付方式, that switch is used instead of this value.
    |
    */

    'fake' => (bool) env('PAYMENT_FAKE_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Unpaid Order Lifetime
    |--------------------------------------------------------------------------
    |
    | Minutes an order waits for payment before it is canceled and its stock
    | released. Stripe Checkout sessions expire 30 minutes earlier, so a
    | customer cannot pay for an order that is about to be canceled.
    |
    */

    'pending_order_minutes' => 90,

];
