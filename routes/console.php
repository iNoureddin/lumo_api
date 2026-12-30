<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

/**
 * يطبع اقتباسًا عشوائيًا في الطرفية عند تشغيل الأمر
 */
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * يمنح المستخدم صلاحية إدارة المتجر أو يسحبها حسب الخيار المحدد
 */
Artisan::command('lumo:manager {email} {--revoke}', function (string $email) {
    $user = User::where('email', strtolower(trim($email)))->firstOrFail();
    $user->forceFill(['is_manager' => ! $this->option('revoke')])->save();
    $this->info($user->is_manager ? 'Manager access granted.' : 'Manager access revoked.');
})->purpose('Grant or revoke store management for an existing account');

/**
 * ينظف كل ساعة طلبات التسجيل التي مضى على انتهاء رمزها عشرون دقيقة على الأقل
 */
Schedule::call(function () {
    DB::table('registration_codes')->where('expires_at', '<=', now()->subMinutes(20))->delete();
})->hourly();

/**
 * يمنح المستخدم صلاحية التوصيل أو يسحبها حسب الخيار المحدد
 */
Artisan::command('lumo:delivery {email} {--revoke}', function (string $email) {
    $user = User::where('email', strtolower(trim($email)))->firstOrFail();
    $user->forceFill(['is_delivery' => ! $this->option('revoke')])->save();
    $this->info($user->is_delivery ? 'Delivery access granted.' : 'Delivery access revoked.');
})->purpose('Grant or revoke delivery access for an existing account');
