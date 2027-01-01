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
    | Storefront Languages
    |--------------------------------------------------------------------------
    |
    | Comma-separated: "en" (English only) or "en,zh_CN" (English + Chinese
    | with a language switcher). With English only, the admin forms hide the
    | Chinese fields; saved Chinese content is kept.
    |
    */

    'storefront_locales' => array_values(array_filter(array_map('trim', explode(',', (string) env('STOREFRONT_LOCALES', 'en'))))),

    /*
    |--------------------------------------------------------------------------
    | Cart Line Limit
    |--------------------------------------------------------------------------
    |
    | Most units of one product (or variant) in a single cart line. LED
    | screens are bought by the cabinet, so this is much higher than in a
    | typical retail store.
    |
    */

    'max_line_quantity' => (int) env('SHOP_MAX_LINE_QUANTITY', 9999),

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
    | Staff addresses for order e-mails (new bank transfer orders, paid orders,
    | payment reminders, auto-canceled orders), separated by commas or new
    | lines. 店铺设置 → 订单通知邮箱 replaces this when filled. Empty = none.
    |
    */

    'order_notification_email' => env('SHOP_ORDER_NOTIFICATION_EMAIL'),

    /*
    |--------------------------------------------------------------------------
    | Statistics Time Zone
    |--------------------------------------------------------------------------
    |
    | Days, weeks and months of 报表 → 访问统计 are counted in this time zone.
    | The rest of the site keeps APP_TIMEZONE.
    |
    */

    'stats_timezone' => env('SHOP_STATS_TIMEZONE', 'Asia/Shanghai'),

];
