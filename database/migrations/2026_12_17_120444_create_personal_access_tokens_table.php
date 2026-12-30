<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ينشئ جدولًا يربط كل رمز دخول بصاحبه وصلاحياته وموعد انتهاء الرمز
     */
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $tableName) {
            $tableName->id();
            $tableName->morphs('tokenable');
            $tableName->text('name');
            $tableName->string('token', 64)->unique();
            $tableName->text('abilities')->nullable();
            $tableName->timestamp('last_used_at')->nullable();
            $tableName->timestamp('expires_at')->nullable()->index();
            $tableName->timestamps();
        });
    }

    /**
     * يحذف جدول رموز الدخول عند التراجع عن هذا الترحيل
     */
    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
