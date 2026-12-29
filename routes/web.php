<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Account\OrderController as AccountOrderController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\QuoteController as AccountQuoteController;
use App\Http\Controllers\Auth\AccountSetupController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Payments\FakePaymentController;
use App\Http\Controllers\Payments\PayPalPaymentController;
use App\Http\Controllers\Payments\StripePaymentController;
use App\Http\Controllers\Storefront\BlogController;
use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\CategoryController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\CompareController;
use App\Http\Controllers\Storefront\ContactController;
use App\Http\Controllers\Storefront\CurrencyController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\LocaleController;
use App\Http\Controllers\Storefront\OrderController;
use App\Http\Controllers\Storefront\PageController;
use App\Http\Controllers\Storefront\ProductCatalogController;
use App\Http\Controllers\Storefront\ProductController;
use App\Http\Controllers\Storefront\ProjectController;
use App\Http\Controllers\Storefront\QuoteController;
use App\Http\Controllers\Storefront\ReviewController;
use App\Http\Controllers\Storefront\SearchController;
use App\Http\Controllers\Storefront\SeoController;
use App\Http\Controllers\Storefront\StatsPingController;
use App\Http\Controllers\Storefront\WishlistController;
use Illuminate\Support\Facades\Route;

// Catalog
Route::get('/', HomeController::class)->name('home');
Route::get('/search', SearchController::class)->name('search');
Route::post('/currency', CurrencyController::class)->name('currency');
Route::post('/locale', LocaleController::class)->name('locale');
Route::get('/products', ProductCatalogController::class)->name('products.index');
Route::get('/category/{category}', [CategoryController::class, 'show'])->name('categories.show');
Route::get('/product/{product}', [ProductController::class, 'show'])->name('products.show');
Route::get('/pages/{page}', [PageController::class, 'show'])->name('pages.show');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,10')->name('contact.store');

// Project cases
Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
Route::get('/projects/{case:slug}', [ProjectController::class, 'show'])->name('projects.show');

// Blog. The category route must come before /blog/{post}.
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/category/{category}', [BlogController::class, 'category'])->name('blog.category');
Route::get('/blog/{post}', [BlogController::class, 'show'])->name('blog.show');
Route::get('/wishlist/sign-in/{product}', [WishlistController::class, 'signIn'])->name('wishlist.sign-in');

// Online quotation. Saved quotations are opened by their secret token, like guest orders.
Route::get('/quote', [QuoteController::class, 'create'])->name('quote.create');
Route::post('/quote/calculate', [QuoteController::class, 'calculate'])->middleware('throttle:120,1')->name('quote.calculate');
Route::post('/quote', [QuoteController::class, 'store'])->middleware('throttle:10,1')->name('quote.store');
Route::get('/quotes/{quote:token}', [QuoteController::class, 'show'])->name('quotes.show');
Route::get('/quotes/{quote:token}/pdf', [QuoteController::class, 'pdf'])->middleware('throttle:20,1')->name('quotes.pdf');
Route::post('/quotes/{quote:token}/cart', [QuoteController::class, 'addToCart'])->middleware('throttle:10,1')->name('quotes.cart');
Route::post('/quotes/{quote:token}/inquiry', [QuoteController::class, 'inquiry'])->middleware('throttle:5,10')->name('quotes.inquiry');

// Compare (session list, guests too)
Route::get('/compare', [CompareController::class, 'index'])->name('compare.index');
Route::post('/compare/{product}', [CompareController::class, 'toggle'])->middleware('throttle:60,1')->name('compare.toggle');
Route::delete('/compare', [CompareController::class, 'clear'])->name('compare.clear');

// 访问统计：打开的页面每分钟报一次「还在线」（不算浏览量）
Route::post('/stats/ping', StatsPingController::class)->middleware('throttle:stats-ping')->name('stats.ping');

// Search engines
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');

// Cart (guests and customers)
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/items', [CartController::class, 'store'])->middleware('throttle:60,1')->name('cart.items.store');
Route::patch('/cart/items/{item}', [CartController::class, 'update'])->name('cart.items.update');
Route::delete('/cart/items/{item}', [CartController::class, 'destroy'])->name('cart.items.destroy');

// Checkout (guests and customers)
Route::get('/checkout', [CheckoutController::class, 'address'])->name('checkout');
Route::post('/checkout', [CheckoutController::class, 'storeAddress'])->name('checkout.address');
Route::get('/checkout/review', [CheckoutController::class, 'review'])->name('checkout.review');
Route::post('/checkout/coupon', [CheckoutController::class, 'applyCoupon'])->middleware('throttle:20,1')->name('checkout.coupon');
Route::delete('/checkout/coupon', [CheckoutController::class, 'removeCoupon'])->name('checkout.coupon.remove');
Route::post('/checkout/place', [CheckoutController::class, 'place'])->middleware('throttle:10,1')->name('checkout.place');
Route::get('/checkout/sign-in', [CheckoutController::class, 'signIn'])->name('checkout.sign-in');

// Order status page. Bound by the order's secret token so guests can open it
// from their email; the admin panel uses the numeric ID.
Route::get('/orders/{order:token}', [OrderController::class, 'show'])->name('orders.show');
Route::post('/orders/{order:token}/pay', [OrderController::class, 'pay'])->middleware('throttle:10,1')->name('orders.pay');

// Payment provider returns and webhooks
Route::get('/payments/stripe/{order:token}/return', [StripePaymentController::class, 'return'])->name('payments.stripe.return');
Route::get('/payments/paypal/{order:token}/return', [PayPalPaymentController::class, 'return'])->name('payments.paypal.return');
Route::get('/payments/test/{order:token}', [FakePaymentController::class, 'show'])->name('payments.fake.show');
Route::post('/payments/test/{order:token}', [FakePaymentController::class, 'complete'])->name('payments.fake.complete');
Route::post('/webhooks/stripe', [StripePaymentController::class, 'webhook'])->name('webhooks.stripe');

// Customer sign-up and sign-in
Route::middleware('guest:web')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);

    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
    // Invitation link for accounts created in the admin: set a password (also confirms the e-mail).
    Route::get('/account/setup/{token}', [AccountSetupController::class, 'create'])->name('account.setup');
    Route::post('/account/setup', [AccountSetupController::class, 'store'])->middleware('throttle:10,1')->name('account.setup.store');
});

Route::middleware('auth:web')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::post('/product/{product}/reviews', [ReviewController::class, 'store'])->middleware('throttle:10,1')->name('reviews.store');
    Route::post('/wishlist/{product}', [WishlistController::class, 'toggle'])->middleware('throttle:60,1')->name('wishlist.toggle');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    // My Account
    Route::prefix('account')->name('account.')->group(function () {
        Route::get('/', [AccountController::class, 'index'])->name('index');

        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password.update');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

        Route::get('/orders', [AccountOrderController::class, 'index'])->name('orders.index');
        Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist');
        Route::get('/quotes', [AccountQuoteController::class, 'index'])->name('quotes');

        Route::get('/addresses', [AddressController::class, 'index'])->name('addresses.index');
        Route::get('/addresses/create', [AddressController::class, 'create'])->name('addresses.create');
        Route::post('/addresses', [AddressController::class, 'store'])->name('addresses.store');
        Route::get('/addresses/{address}/edit', [AddressController::class, 'edit'])->whereNumber('address')->name('addresses.edit');
        Route::put('/addresses/{address}', [AddressController::class, 'update'])->whereNumber('address')->name('addresses.update');
        Route::post('/addresses/{address}/default', [AddressController::class, 'setDefault'])->whereNumber('address')->name('addresses.default');
        Route::delete('/addresses/{address}', [AddressController::class, 'destroy'])->whereNumber('address')->name('addresses.destroy');
    });
});
