<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Stripe
    |--------------------------------------------------------------------------
    |
    | Cards, Apple Pay and Google Pay through Stripe Checkout. Enabled when
    | the secret key is set. Use sk_test_... keys until the store goes live.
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
    | PayPal Checkout (Orders v2 API). Enabled when both credentials are set.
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
    | accounts. It never works when APP_ENV=production.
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
