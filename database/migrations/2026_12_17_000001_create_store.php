<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ينشئ جداول المنتجات وحالة التسوق والطلبات وبنودها
     * يمنع تكرار معرّف الشراء للمستخدم نفسه
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->string('id')->primary();
            foreach (['name', 'category', 'color'] as $field) {
                $table->string($field);
            }
            $table->text('description');
            foreach (['price', 'old', 'stock'] as $field) {
                $table->unsignedInteger($field);
            }
            $table->decimal('rating', 2, 1);
            $table->json('sizes');
            $table->timestamps();
        });
        Schema::create('shopping_states', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->json('details');
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('request_id', 64);
            $table->unique(['user_id', 'request_id']);
            $table->string('status')->default('Processing');
            $table->text('address');
            $table->string('payment');
            foreach (['subtotal', 'discount', 'shipping', 'total'] as $field) {
                $table->unsignedInteger($field);
            }
            $table->timestamps();
        });
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('product_id');
            $table->foreign('product_id')->references('id')->on('products');
            $table->string('size');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price');
        });
    }

    /**
     * يحذف بنود الطلبات أولًا لأنها مرتبطة بالطلبات والمنتجات
     */
    public function down(): void
    {
        foreach (['order_items', 'orders', 'shopping_states', 'products'] as $tableName) {
            Schema::dropIfExists($tableName);
        }
    }
};
