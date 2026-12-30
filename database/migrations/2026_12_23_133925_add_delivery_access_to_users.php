<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * يضيف صلاحية دخول لوحة التوصيل، وتكون معطّلة للحسابات افتراضيًا
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $tableName) {
            $tableName->boolean('is_delivery')->default(false);
        });
    }

    /**
     * يزيل حقل صلاحية التوصيل من حسابات المستخدمين
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $tableName) {
            $tableName->dropColumn('is_delivery');
        });
    }
};
