<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * تُسجّل هنا الخدمات التي ينشئها لارافيل عند الحاجة
     */
    public function register(): void
    {
        //
    }

    /**
     * يستدعي لارافيل هذه الدالة لتهيئة التطبيق بعد تسجيل الخدمات
     */
    public function boot(): void
    {
        //
    }
}
