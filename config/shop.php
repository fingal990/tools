<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Admin Panel Path
    |--------------------------------------------------------------------------
    |
    | URL path of the back-office panel, e.g. "admin" serves it at /admin.
    | Use a less predictable value in production.
    |
    */

    'admin_path' => env('ADMIN_PATH', 'admin'),

    /*
    |--------------------------------------------------------------------------
    | Admin Two-Factor Authentication
    |--------------------------------------------------------------------------
    |
    | When true, every admin must set up an authenticator app (Google
    | Authenticator, Authy, 1Password...) after signing in.
    |
    */

    'admin_require_mfa' => (bool) env('ADMIN_REQUIRE_MFA', true),

    /*
    |--------------------------------------------------------------------------
    | Admin Login Prefill (local only)
    |--------------------------------------------------------------------------
    |
    | Pre-fills the admin login form for local development. Ignored unless
    | APP_ENV=local, so credentials never appear on a live login page.
    |
    */

    'admin_login_prefill' => [
        'email' => env('ADMIN_LOGIN_EMAIL'),
        'password' => env('ADMIN_LOGIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Store Currency
    |--------------------------------------------------------------------------
    |
    | ISO 4217 code. All prices are stored in this currency's minor unit.
    |
    */

    'currency' => env('SHOP_CURRENCY', 'USD'),

    /*
    |--------------------------------------------------------------------------
    | Storefront Pagination
    |--------------------------------------------------------------------------
    */

    'products_per_page' => 24,

    /*
    |--------------------------------------------------------------------------
    | New Order Notifications
    |--------------------------------------------------------------------------
    |
    | Address that receives an email for every paid order. Leave empty to
    | turn the notification off.
    |
    */

    'order_notification_email' => env('SHOP_ORDER_NOTIFICATION_EMAIL'),

];
