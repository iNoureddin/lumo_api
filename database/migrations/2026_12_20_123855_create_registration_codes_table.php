<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ينشئ جدولًا يحفظ مؤقتًا بيانات التسجيل وبصمة رمز التحقق
     * يسجّل أيضًا عدد المحاولات وموعد انتهاء صلاحية الرمز
     */
    public function up(): void
    {
        Schema::create('registration_codes', function (Blueprint $tableName) {
            $tableName->string('email')->primary();
            $tableName->uuid('challenge')->unique();
            $tableName->string('name');
            $tableName->string('password_hash');
            $tableName->string('digest');
            $tableName->unsignedTinyInteger('attempts')->default(0);
            $tableName->timestamp('expires_at')->index();
        });
    }

    /**
     * يحذف جدول طلبات التسجيل التي لم يكتمل تأكيدها
     */
    public function down(): void
    {
        Schema::dropIfExists('registration_codes');
    }
};
