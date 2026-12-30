<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ينشئ جداول المهام المنتظرة ومجموعات المهام والمهام التي فشل تنفيذها
     */
    public function up(): void
    {
        Schema::create('jobs', function (Blueprint $tableName) {
            $tableName->id();
            $tableName->string('queue')->index();
            $tableName->longText('payload');
            $tableName->unsignedSmallInteger('attempts');
            $tableName->unsignedInteger('reserved_at')->nullable();
            $tableName->unsignedInteger('available_at');
            $tableName->unsignedInteger('created_at');
        });

        Schema::create('job_batches', function (Blueprint $tableName) {
            $tableName->string('id')->primary();
            $tableName->string('name');
            $tableName->integer('total_jobs');
            $tableName->integer('pending_jobs');
            $tableName->integer('failed_jobs');
            $tableName->longText('failed_job_ids');
            $tableName->mediumText('options')->nullable();
            $tableName->integer('cancelled_at')->nullable();
            $tableName->integer('created_at');
            $tableName->integer('finished_at')->nullable();
        });

        Schema::create('failed_jobs', function (Blueprint $tableName) {
            $tableName->id();
            $tableName->string('uuid')->unique();
            $tableName->string('connection');
            $tableName->string('queue');
            $tableName->longText('payload');
            $tableName->longText('exception');
            $tableName->timestamp('failed_at')->useCurrent();

            $tableName->index(['connection', 'queue', 'failed_at']);
        });
    }

    /**
     * يحذف جداول قائمة الانتظار ومجموعات المهام والمهام الفاشلة
     */
    public function down(): void
    {
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('failed_jobs');
    }
};
