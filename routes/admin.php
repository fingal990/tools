<?php

use App\Http\Controllers\Admin\AdminAccountController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Admin\Auth\TwoFactorSetupController;
use App\Http\Controllers\Admin\BlogCategoryController;
use App\Http\Controllers\Admin\BlogPostController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductCsvController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ReviewController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\ShippingZoneController;
use App\Http\Controllers\Admin\StoreSettingsController;
use App\Http\Controllers\Admin\TaxRateController;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Http\Middleware\EnsureAdminTwoFactor;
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
        Route::post('/two-factor/recovery-codes', [TwoFactorSetupController::class, 'regenerate'])->name('two-factor.recovery-codes.regenerate');
        Route::delete('/two-factor', [TwoFactorSetupController::class, 'destroy'])->name('two-factor.destroy');

        // 销售管理
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/export', [OrderController::class, 'export'])->middleware('throttle:10,1')->name('orders.export');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::post('/orders/{order}/ship', [OrderController::class, 'ship'])->whereNumber('order')->name('orders.ship');
        Route::post('/orders/{order}/complete', [OrderController::class, 'complete'])->whereNumber('order')->name('orders.complete');
        Route::post('/orders/{order}/refund', [OrderController::class, 'refund'])->whereNumber('order')->name('orders.refund');
        Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');

        Route::post('/contact-messages/bulk-destroy', [ContactMessageController::class, 'bulkDestroy'])->name('contact-messages.bulk-destroy');
        Route::resource('contact-messages', ContactMessageController::class)->only(['index', 'show', 'update', 'destroy'])->whereNumber('contact_message');

        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{user}', [CustomerController::class, 'show'])->whereNumber('user')->name('customers.show');
        Route::post('/customers/{user}/password-reset', [CustomerController::class, 'sendPasswordReset'])->whereNumber('user')->middleware('throttle:6,1')->name('customers.password-reset');

        // 商品目录
        Route::get('/products/export/{type}', [ProductCsvController::class, 'export'])->name('products.export');
        Route::post('/products/import', [ProductCsvController::class, 'import'])->middleware('throttle:10,1')->name('products.import');
        Route::post('/products/bulk-destroy', [ProductController::class, 'bulkDestroy'])->name('products.bulk-destroy');
        Route::patch('/products/{product:id}/toggle', [ProductController::class, 'toggle'])->name('products.toggle');
        Route::resource('products', ProductController::class)->except('show')->scoped(['product' => 'id']);
        Route::post('/categories/bulk-destroy', [CategoryController::class, 'bulkDestroy'])->name('categories.bulk-destroy');
        Route::patch('/categories/{category:id}/toggle', [CategoryController::class, 'toggle'])->name('categories.toggle');
        Route::resource('categories', CategoryController::class)->except('show')->scoped(['category' => 'id']);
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

        Route::post('/pages/presets', [PageController::class, 'createPresets'])->name('pages.presets');
        Route::patch('/pages/{page:id}/toggle', [PageController::class, 'toggle'])->name('pages.toggle');
        Route::resource('pages', PageController::class)->except('show')->scoped(['page' => 'id']);

        Route::post('/blog-posts/bulk-destroy', [BlogPostController::class, 'bulkDestroy'])->name('blog-posts.bulk-destroy');
        Route::resource('blog-posts', BlogPostController::class)->except('show')->scoped(['blog_post' => 'id']);
        Route::patch('/blog-categories/{blog_category:id}/toggle', [BlogCategoryController::class, 'toggle'])->name('blog-categories.toggle');
        Route::resource('blog-categories', BlogCategoryController::class)->except('show')->scoped(['blog_category' => 'id']);

        // 系统设置
        Route::get('/store-settings', [StoreSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/store-settings', [StoreSettingsController::class, 'update'])->name('settings.update');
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
