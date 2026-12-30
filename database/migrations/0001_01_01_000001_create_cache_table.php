<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ينشئ جدولًا للبيانات المؤقتة وآخر للأقفال التي تمنع تزامن العملية نفسها
     */
    public function up(): void
    {
        Schema::create('cache', function (Blueprint $tableName) {
            $tableName->string('key')->primary();
            $tableName->mediumText('value');
            $tableName->bigInteger('expiration')->index();
        });

        Schema::create('cache_locks', function (Blueprint $tableName) {
            $tableName->string('key')->primary();
            $tableName->string('owner');
            $tableName->bigInteger('expiration')->index();
        });
    }

    /**
     * يحذف جدولي البيانات المؤقتة والأقفال
     */
    public function down(): void
    {
        Schema::dropIfExists('cache');
        Schema::dropIfExists('cache_locks');
    }
};
