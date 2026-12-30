<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * يوزّع المخزون حسب اللون والمقاس
     * يضيف صلاحية المدير وبيانات الصور والتنبيهات
     */
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_manager')->default(false));
        Schema::table('products', function (Blueprint $table) {
            $table->string('image_path')->nullable();
            $table->text('size_guide')->nullable();
            $table->unsignedInteger('version')->default(0);
        });
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->string('product_id');
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->string('color', 64);
            $table->string('size', 32);
            $table->unsignedInteger('stock');
            $table->unique(['product_id', 'color', 'size']);
        });
        foreach (DB::table('products')->get() as $product) {
            $sizes = json_decode($product->sizes, true, flags: JSON_THROW_ON_ERROR);
            foreach ($sizes as $index => $size) {
                DB::table('product_variants')->insert([
                    'product_id' => $product->id,
                    'color' => $product->color,
                    'size' => $size,
                    'stock' => intdiv($product->stock, count($sizes)) + (int) ($index < $product->stock % count($sizes)),
                ]);
            }
        }
        Schema::table('cart_items', fn (Blueprint $table) => $table->dropUnique(['user_id', 'product_id', 'size']));
        foreach (['cart_items', 'order_items'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->string('color', 64)->default(''));
        }
        Schema::table('cart_items', fn (Blueprint $table) => $table->unique(['user_id', 'product_id', 'size', 'color']));
        Schema::create('stock_alerts', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->primary(['user_id', 'variant_id']);
        });
        Schema::table('notifications', fn (Blueprint $table) => $table->string('product_id')->nullable());
        Schema::create('push_devices', function (Blueprint $table) {
            $table->uuid('subscription_id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('token_id')->unique()->constrained('personal_access_tokens')->cascadeOnDelete();
        });
    }

    /**
     * يتأكد أولًا من خلو السلال والطلبات من ألوان إضافية
     * يحذف بعدها جداول الخيارات والتنبيهات وحقول الإدارة
     */
    public function down(): void
    {
        if (DB::table('cart_items')->where('color', '!=', '')->exists() || DB::table('order_items')->where('color', '!=', '')->exists()) {
            throw new RuntimeException('Archive multi-color purchases before rolling back inventory.');
        }
        Schema::dropIfExists('push_devices');
        Schema::table('notifications', fn (Blueprint $table) => $table->dropColumn('product_id'));
        Schema::dropIfExists('stock_alerts');
        Schema::table('cart_items', fn (Blueprint $table) => $table->dropUnique(['user_id', 'product_id', 'size', 'color']));
        foreach (['cart_items', 'order_items'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('color'));
        }
        Schema::table('cart_items', fn (Blueprint $table) => $table->unique(['user_id', 'product_id', 'size']));
        Schema::dropIfExists('product_variants');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['image_path', 'size_guide', 'version']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_manager'));
    }
};
