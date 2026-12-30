<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ينشئ جداول المستخدمين ورموز إعادة تعيين كلمة المرور وجلسات المتصفح
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $tableName) {
            $tableName->id();
            $tableName->string('name');
            $tableName->string('email')->unique();
            $tableName->timestamp('email_verified_at')->nullable();
            $tableName->string('password');
            $tableName->rememberToken();
            $tableName->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $tableName) {
            $tableName->string('email')->primary();
            $tableName->string('token');
            $tableName->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $tableName) {
            $tableName->string('id')->primary();
            $tableName->foreignId('user_id')->nullable()->index();
            $tableName->string('ip_address', 45)->nullable();
            $tableName->text('user_agent')->nullable();
            $tableName->longText('payload');
            $tableName->integer('last_activity')->index();
        });
    }

    /**
     * يحذف جداول المستخدمين ورموز إعادة تعيين كلمة المرور والجلسات
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
