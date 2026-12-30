<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AlertsController;
use App\Http\Controllers\BasketController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DeliveryLocationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\RecoveryController;
use App\Http\Controllers\ShoppingController;
use App\Models\Product;
use Illuminate\Support\Facades\Route;

/**
 * يجمع مسارات الإصدار الأول ويتيح تصفّح المنتجات للزوّار
 */
Route::prefix('v1')->group(function () {
    Route::get('products', [CatalogController::class, 'products']);
    Route::get('categories', [CatalogController::class, 'categories']);
    Route::get('categories/{category}/products', [CatalogController::class, 'products']);
    Route::get('banners', [CatalogController::class, 'banners']);
    Route::get('products/{product}/reviews', [CatalogController::class, 'reviews']);

    /**
     * يبحث لارافيل عن المنتج باستخدام المعرّف الموجود في الرابط
     * إذا لم يجده يعيد خطأ يفيد بأن المنتج غير موجود
     */
    Route::get('products/{product}', fn (Product $product) => $product);

    /**
     * يسمح بعشر محاولات في الدقيقة للتسجيل والدخول واستعادة كلمة المرور
     */
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('register', [AccountController::class, 'register']);
        Route::post('register/verify', [AccountController::class, 'verifyRegistration']);
        Route::post('register/resend', [AccountController::class, 'resendRegistration']);
        Route::post('forgot-password', [RecoveryController::class, 'forgot']);
        Route::post('verify-otp', [RecoveryController::class, 'verify']);
        Route::post('reset-password', [RecoveryController::class, 'reset']);
        Route::post('login', [AccountController::class, 'login']);
        Route::post('login/google', [AccountController::class, 'google']);
    });

    /**
     * يتحقق سانكتوم من هوية المستخدم قبل فتح حسابه وسلته وطلباته
     */
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('products/{product}/reviews', [CatalogController::class, 'post']);
        Route::put('reviews/{id}', [CatalogController::class, 'review'])->whereNumber('id');
        Route::delete('reviews/{id}', [CatalogController::class, 'review'])->whereNumber('id');

        Route::get('favorites', [BasketController::class, 'favorites']);
        Route::post('favorites', [BasketController::class, 'favorite']);
        Route::delete('favorites/{product}', [BasketController::class, 'unfavorite']);

        Route::get('cart', [BasketController::class, 'cart']);
        Route::post('cart/items', [BasketController::class, 'add']);
        Route::patch('cart/items/{id}', [BasketController::class, 'quantity'])->whereNumber('id');
        Route::delete('cart/items/{id}', [BasketController::class, 'remove'])->whereNumber('id');
        Route::delete('cart', [BasketController::class, 'remove']);

        /**
         * يسمح بعشرين طلبًا في الدقيقة للبحث عن العنوان بالنص أو بالإحداثيات
         */
        Route::middleware('throttle:20,1')->group(function () {
            Route::get('delivery-location/search', [DeliveryLocationController::class, 'search']);
            Route::get('delivery-location/reverse', [DeliveryLocationController::class, 'reverse']);
        });

        Route::get('addresses', [BasketController::class, 'addresses']);
        Route::post('addresses', [BasketController::class, 'address']);
        Route::put('addresses/{id}', [BasketController::class, 'address'])->whereNumber('id');
        Route::delete('addresses/{id}', [BasketController::class, 'address'])->whereNumber('id');
        Route::patch('addresses/{id}/default', [BasketController::class, 'address'])->whereNumber('id')->name('addresses.default');

        Route::get('profile', [BasketController::class, 'profile']);
        Route::put('profile', [BasketController::class, 'updateProfile']);
        Route::post('profile/avatar', [BasketController::class, 'avatar']);

        Route::post('coupons/validate', [BasketController::class, 'validateCoupon']);
        Route::post('cart/coupon', [BasketController::class, 'coupon']);
        Route::delete('cart/coupon', [BasketController::class, 'coupon']);

        Route::get('orders/{id}', [ActivityController::class, 'order'])->whereNumber('id');
        Route::get('orders/{id}/tracking', [ActivityController::class, 'tracking'])->whereNumber('id');

        Route::get('notifications', [ActivityController::class, 'notifications']);
        Route::patch('notifications/read', [ActivityController::class, 'read']);
        Route::patch('notifications/{id}/read', [ActivityController::class, 'read'])->whereNumber('id');
        Route::delete('notifications/{id}', [ActivityController::class, 'delete'])->whereNumber('id');

        Route::post('payments', [ActivityController::class, 'payment']);
        Route::post('payments/{id}/verify', [ActivityController::class, 'verify'])->whereNumber('id');

        Route::put('alerts/{variant}', [AlertsController::class, 'subscribe']);
        Route::delete('alerts/{variant}', [AlertsController::class, 'unsubscribe']);
        Route::put('push-device', [AlertsController::class, 'device']);

        Route::post('orders/{id}/reorder', [BasketController::class, 'reorder'])->whereNumber('id');

        Route::post('logout', [AccountController::class, 'logout']);
        Route::put('password', [AccountController::class, 'password']);
        Route::delete('account', [AccountController::class, 'destroy']);
        Route::get('shop', [ShoppingController::class, 'show']);
        Route::put('shop', [ShoppingController::class, 'update']);
        Route::get('orders', [OrderController::class, 'index']);
        Route::post('orders', [OrderController::class, 'store']);
        Route::post('orders/{id}/cancel', [OrderController::class, 'cancel'])->whereNumber('id');
    });
});
