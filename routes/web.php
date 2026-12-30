<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\DeliveryController;
use App\Http\Middleware\RequireManager;
use Illuminate\Support\Facades\Route;

/**
 * يعرض صفحة الترحيب عند فتح الموقع من المتصفح
 */
Route::get('/', function () {
    return view('welcome');
});

Route::get('/product-images/{file}', [AdminController::class, 'image'])->where('file', '[a-zA-Z0-9]+[.](jpg|jpeg|png|webp)')->name('product.image');

/**
 * يجمع مسارات دخول المدير وإدارة المنتجات والطلبات
 */
Route::prefix('admin')->name('admin.')->controller(AdminController::class)->group(function () {
    Route::get('/login', 'login')->name('login');
    Route::post('/login', 'authenticate')->middleware('throttle:6,1')->name('authenticate');
    Route::post('/logout', 'logout')->name('logout');

    /**
     * يحمي صفحات إدارة المتجر بصلاحية المدير بعد تسجيل الدخول
     */
    Route::middleware(RequireManager::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/products/new', 'editor')->name('new');
        Route::get('/products/{product}', 'editor')->name('edit');
        Route::post('/products/{product?}', 'save')->name('save');
        Route::post('/orders/{order}', 'status')->name('status');
    });
});

/**
 * يجمع مسارات الدخول والخروج وقائمة الطلبات المشحونة لموظفي التوصيل
 */
Route::prefix('delivery')->name('delivery.')->controller(DeliveryController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/login', 'login')->name('login');
    Route::post('/login', 'authenticate')->middleware('throttle:6,1')->name('authenticate');
    Route::post('/logout', [AdminController::class, 'logout'])->name('logout');
});
