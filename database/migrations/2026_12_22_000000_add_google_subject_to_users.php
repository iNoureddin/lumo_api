<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * يضيف لكل مستخدم معرّفًا اختياريًا لحساب جوجل ويمنع تكراره
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $tableName) {
            $tableName->string('google_subject')->nullable()->unique();
        });
    }

    /**
     * يحذف قيد التفرّد ثم يزيل معرّف جوجل من جدول المستخدمين
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $tableName) {
            $tableName->dropUnique(['google_subject']);
            $tableName->dropColumn('google_subject');
        });
    }
};
