<?php

use App\Http\Controllers\Admin\AdminAccountController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Admin\Auth\TwoFactorSetupController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\BlogCategoryController;
use App\Http\Controllers\Admin\BlogPostController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerReplyController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\OrderFormController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductCsvController;
use App\Http\Controllers\Admin\ProductSetupController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ProformaController;
use App\Http\Controllers\Admin\ProjectCaseController;
use App\Http\Controllers\Admin\QuoteController;
use App\Http\Controllers\Admin\ReplyTemplateController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\ShippingZoneController;
use App\Http\Controllers\Admin\SpecTemplateController;
use App\Http\Controllers\Admin\StatisticsController;
use App\Http\Controllers\Admin\StoreSettingsController;
use App\Http\Controllers\Admin\TaxRateController;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Http\Middleware\EnsureAdminTwoFactor;
use App\Payments\PaymentSettings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

/*
| 后台路由。bootstrap/app.php 统一加上 /{ADMIN_PATH} 前缀、admin. 名称前缀和
| web + SetAdminLocale 中间件。
*/

Route::middleware('guest:admin')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1')->name('login.store');
});

Route::middleware(['auth:admin', AuthenticateSession::class, EnsureAdminIsActive::class])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // 两步验证：这几个页面在通过验证之前也要能打开。
    Route::prefix('two-factor')->name('two-factor.')->controller(TwoFactorChallengeController::class)->group(function () {
        Route::get('/challenge', 'create')->name('challenge');
        Route::post('/challenge', 'store')->middleware('throttle:10,1')->name('challenge.store');
    });
    Route::prefix('two-factor')->name('two-factor.')->controller(TwoFactorSetupController::class)->group(function () {
        Route::get('/setup', 'create')->name('setup');
        Route::post('/setup', 'store')->middleware('throttle:10,1')->name('setup.store');
        Route::get('/recovery-codes', 'recoveryCodes')->name('recovery-codes');
    });

    Route::middleware(EnsureAdminTwoFactor::class)->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/search', SearchController::class)->middleware('throttle:120,1')->name('search');

        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
        Route::put('/profile/leads', [ProfileController::class, 'updateLeads'])->name('profile.leads');
        Route::post('/two-factor/recovery-codes', [TwoFactorSetupController::class, 'regenerate'])->name('two-factor.recovery-codes.regenerate');
        Route::delete('/two-factor', [TwoFactorSetupController::class, 'destroy'])->name('two-factor.destroy');

        // 销售管理
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/export', [OrderController::class, 'export'])->middleware('throttle:10,1')->name('orders.export');
        Route::get('/orders/create', [OrderFormController::class, 'create'])->name('orders.create');
        Route::post('/orders', [OrderFormController::class, 'store'])->name('orders.store');
        Route::get('/orders/lookup/products', [OrderFormController::class, 'products'])->name('orders.lookup.products');
        Route::get('/orders/lookup/customers', [OrderFormController::class, 'customers'])->name('orders.lookup.customers');
        Route::get('/orders/{order}/edit', [OrderFormController::class, 'edit'])->whereNumber('order')->name('orders.edit');
        Route::put('/orders/{order}', [OrderFormController::class, 'update'])->whereNumber('order')->name('orders.update');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::post('/orders/{order}/ship', [OrderController::class, 'ship'])->whereNumber('order')->name('orders.ship');
        Route::post('/orders/{order}/complete', [OrderController::class, 'complete'])->whereNumber('order')->name('orders.complete');
        Route::post('/orders/{order}/refund', [OrderController::class, 'refund'])->whereNumber('order')->name('orders.refund');
        Route::post('/orders/{order}/confirm-payment', [OrderController::class, 'confirmPayment'])->whereNumber('order')->name('orders.confirm-payment');
        Route::post('/orders/{order}/payments', [OrderController::class, 'recordPayment'])->whereNumber('order')->name('orders.record-payment');
        Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');
        Route::get('/orders/{order}/proforma', [ProformaController::class, 'download'])->whereNumber('order')->middleware('throttle:proforma-pdf')->name('orders.proforma');
        Route::post('/orders/{order}/proforma/send', [ProformaController::class, 'send'])->whereNumber('order')->middleware('throttle:customer-reply')->name('orders.proforma.send');

        Route::get('/quotes/export', [QuoteController::class, 'export'])->middleware('throttle:10,1')->name('quotes.export');
        Route::post('/quotes/bulk-destroy', [QuoteController::class, 'bulkDestroy'])->name('quotes.bulk-destroy');
        Route::post('/quotes/bulk-assign', [QuoteController::class, 'bulkAssign'])->name('quotes.bulk-assign');
        Route::get('/quotes/{quote}/pdf', [QuoteController::class, 'pdf'])->whereNumber('quote')->middleware('throttle:30,1')->name('quotes.pdf');
        // 回复客户：当场发邮件，命名限流器（普通 throttle:x,y 和导出、搜索共用一个计数）
        Route::post('/quotes/{quote}/reply', [CustomerReplyController::class, 'quote'])->whereNumber('quote')->middleware('throttle:customer-reply')->name('quotes.reply');
        Route::resource('quotes', QuoteController::class)->only(['index', 'show', 'update', 'destroy'])->whereNumber('quote');

        Route::get('/contact-messages/export', [ContactMessageController::class, 'export'])->middleware('throttle:10,1')->name('contact-messages.export');
        Route::post('/contact-messages/bulk-destroy', [ContactMessageController::class, 'bulkDestroy'])->name('contact-messages.bulk-destroy');
        Route::post('/contact-messages/bulk-status', [ContactMessageController::class, 'bulkStatus'])->name('contact-messages.bulk-status');
        Route::post('/contact-messages/bulk-assign', [ContactMessageController::class, 'bulkAssign'])->name('contact-messages.bulk-assign');
        Route::post('/contact-messages/{contact_message}/reply', [CustomerReplyController::class, 'inquiry'])->whereNumber('contact_message')->middleware('throttle:customer-reply')->name('contact-messages.reply');
        Route::get('/contact-messages/{contact_message}/attachments/{attachment}', [ContactMessageController::class, 'attachment'])->whereNumber(['contact_message', 'attachment'])->name('contact-messages.attachment');
        Route::resource('contact-messages', ContactMessageController::class)->only(['index', 'show', 'update', 'destroy'])->whereNumber('contact_message');

        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::get('/customers/lookup', [CustomerController::class, 'lookup'])->name('customers.lookup');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('/customers/{user}', [CustomerController::class, 'show'])->whereNumber('user')->name('customers.show');
        Route::get('/customers/{user}/edit', [CustomerController::class, 'edit'])->whereNumber('user')->name('customers.edit');
        Route::put('/customers/{user}', [CustomerController::class, 'update'])->whereNumber('user')->name('customers.update');
        Route::post('/customers/{user}/invite', [CustomerController::class, 'invite'])->whereNumber('user')->middleware('throttle:6,1')->name('customers.invite');
        Route::post('/customers/{user}/password-reset', [CustomerController::class, 'sendPasswordReset'])->whereNumber('user')->middleware('throttle:6,1')->name('customers.password-reset');

        // 商品目录
        Route::get('/products/export/{type}', [ProductCsvController::class, 'export'])->name('products.export');
        Route::post('/products/import', [ProductCsvController::class, 'import'])->middleware('throttle:10,1')->name('products.import');
        Route::post('/products/bulk-destroy', [ProductController::class, 'bulkDestroy'])->name('products.bulk-destroy');
        Route::post('/products/bulk-update', [ProductController::class, 'bulkUpdate'])->name('products.bulk-update');
        Route::patch('/products/{product:id}/toggle', [ProductController::class, 'toggle'])->name('products.toggle');
        Route::patch('/products/{product:id}/template', [ProductController::class, 'switchTemplate'])->name('products.template');
        // 新建商品：分步向导（编辑已有商品用完整编辑页）
        Route::get('/products/create', [ProductSetupController::class, 'create'])->name('products.create');
        Route::post('/products/setup', [ProductSetupController::class, 'store'])->name('products.setup.store');
        Route::get('/products/{product:id}/setup/{step}', [ProductSetupController::class, 'show'])->whereNumber('step')->name('products.setup');
        Route::put('/products/{product:id}/setup/{step}', [ProductSetupController::class, 'update'])->whereNumber('step')->name('products.setup.update');
        Route::post('/products/{product:id}/duplicate', [ProductController::class, 'duplicate'])->name('products.duplicate');
        Route::resource('products', ProductController::class)->except(['show', 'create'])->scoped(['product' => 'id']);
        Route::post('/categories/bulk-destroy', [CategoryController::class, 'bulkDestroy'])->name('categories.bulk-destroy');
        Route::put('/categories/tree', [CategoryController::class, 'tree'])->name('categories.tree');
        Route::patch('/categories/{category:id}/toggle', [CategoryController::class, 'toggle'])->name('categories.toggle');
        Route::resource('categories', CategoryController::class)->except('show')->scoped(['category' => 'id']);
        Route::resource('spec-templates', SpecTemplateController::class)->except('show')->whereNumber('spec_template');
        Route::post('/brands/bulk-destroy', [BrandController::class, 'bulkDestroy'])->name('brands.bulk-destroy');
        Route::patch('/brands/{brand:id}/toggle', [BrandController::class, 'toggle'])->name('brands.toggle');
        Route::resource('brands', BrandController::class)->except('show')->scoped(['brand' => 'id']);

        Route::get('/reviews', [ReviewController::class, 'index'])->name('reviews.index');
        Route::post('/reviews/bulk/{action}', [ReviewController::class, 'bulk'])->whereIn('action', ['approve', 'reject', 'delete'])->name('reviews.bulk');
        Route::post('/reviews/{review}/approve', [ReviewController::class, 'approve'])->whereNumber('review')->name('reviews.approve');
        Route::post('/reviews/{review}/reject', [ReviewController::class, 'reject'])->whereNumber('review')->name('reviews.reject');
        Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])->whereNumber('review')->name('reviews.destroy');

        // 内容管理：文件管理器和媒体库接口（图片选择器也用）
        Route::get('/file-manager', [MediaController::class, 'index'])->name('media.index');
        Route::prefix('media')->name('media.')->controller(MediaController::class)->group(function () {
            Route::get('/folders', 'folders')->name('folders');
            Route::post('/folders', 'storeFolder')->name('folders.store');
            Route::patch('/folders/{folder}', 'renameFolder')->whereNumber('folder')->name('folders.rename');
            Route::delete('/folders/{folder}', 'destroyFolder')->whereNumber('folder')->name('folders.destroy');
            Route::get('/files', 'files')->name('files');
            Route::post('/files', 'upload')->middleware('throttle:30,1')->name('files.upload');
            Route::post('/editor-upload', 'editorUpload')->middleware('throttle:60,1')->name('editor-upload');
            Route::post('/files/move', 'move')->name('files.move');
            Route::post('/files/delete', 'destroy')->name('files.destroy');
            Route::get('/files/{file}', 'show')->whereNumber('file')->name('files.show');
            Route::patch('/files/{file}', 'rename')->whereNumber('file')->name('files.rename');
        });

        Route::patch('/banners/{banner:id}/toggle', [BannerController::class, 'toggle'])->name('banners.toggle');
        Route::resource('banners', BannerController::class)->except('show')->scoped(['banner' => 'id']);

        Route::post('/project-cases/bulk-destroy', [ProjectCaseController::class, 'bulkDestroy'])->name('project-cases.bulk-destroy');
        Route::patch('/project-cases/{project_case:id}/toggle', [ProjectCaseController::class, 'toggle'])->name('project-cases.toggle');
        Route::resource('project-cases', ProjectCaseController::class)->except('show')->scoped(['project_case' => 'id']);

        Route::post('/pages/presets', [PageController::class, 'createPresets'])->name('pages.presets');
        Route::patch('/pages/{page:id}/toggle', [PageController::class, 'toggle'])->name('pages.toggle');
        Route::resource('pages', PageController::class)->except('show')->scoped(['page' => 'id']);

        Route::post('/blog-posts/bulk-destroy', [BlogPostController::class, 'bulkDestroy'])->name('blog-posts.bulk-destroy');
        Route::resource('blog-posts', BlogPostController::class)->except('show')->scoped(['blog_post' => 'id']);
        Route::patch('/blog-categories/{blog_category:id}/toggle', [BlogCategoryController::class, 'toggle'])->name('blog-categories.toggle');
        Route::resource('blog-categories', BlogCategoryController::class)->except('show')->scoped(['blog_category' => 'id']);

        // 报表：访问统计
        Route::prefix('statistics')->name('statistics.')->controller(StatisticsController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            // Polled every 30 seconds: no shared throttle counter, or exports would be blocked.
            Route::get('/online', 'online')->name('online');
            Route::get('/export', 'export')->middleware('throttle:10,1')->name('export');
            Route::put('/settings', 'updateSettings')->middleware('throttle:stats-geoip')->name('settings.update');
            Route::post('/geoip-update', 'updateGeoIp')->middleware('throttle:stats-geoip')->name('geoip.update');
        });

        // 系统设置
        Route::get('/store-settings', [StoreSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/store-settings', [StoreSettingsController::class, 'update'])->name('settings.update');
        Route::post('/store-settings/test-mail', [StoreSettingsController::class, 'testMail'])->middleware('throttle:5,1')->name('settings.test-mail');
        // 系统设置：回复模板（权限跟店铺设置共用）
        Route::resource('reply-templates', ReplyTemplateController::class)->except('show')->whereNumber('reply_template');
        // 系统设置：支付方式
        Route::get('/payments', [PaymentMethodController::class, 'index'])->name('payments.index');
        Route::put('/payments/{code}', [PaymentMethodController::class, 'update'])->whereIn('code', PaymentSettings::CODES)->name('payments.update');
        Route::post('/payments/{code}/test-connection', [PaymentMethodController::class, 'testConnection'])->whereIn('code', PaymentSettings::CODES)->middleware('throttle:10,1')->name('payments.test-connection');
        Route::post('/payments/{code}/test-payment', [PaymentMethodController::class, 'testPayment'])->whereIn('code', ['stripe', 'paypal'])->middleware('throttle:5,1')->name('payments.test-payment');
        Route::get('/payments/{code}/test-return', [PaymentMethodController::class, 'testReturn'])->whereIn('code', ['stripe', 'paypal'])->name('payments.test-return');

        // 内容管理：导航菜单
        Route::get('/menu', [MenuController::class, 'edit'])->name('menu.edit');
        Route::put('/menu', [MenuController::class, 'update'])->name('menu.update');
        Route::post('/menu/reset', [MenuController::class, 'reset'])->name('menu.reset');
        Route::post('/admin-accounts/{account}/reset-two-factor', [AdminAccountController::class, 'resetTwoFactor'])->middleware('throttle:10,1')->name('admins.reset-two-factor');
        Route::resource('admin-accounts', AdminAccountController::class)->except('show')->names('admins')->parameters(['admin-accounts' => 'account']);
        Route::resource('roles', RoleController::class)->except('show');

        // 营销推广
        Route::resource('coupons', CouponController::class)->except('show');

        // 物流与税率
        Route::resource('shipping-zones', ShippingZoneController::class)->except('show');
        Route::resource('tax-rates', TaxRateController::class)->except('show');
    });
});
