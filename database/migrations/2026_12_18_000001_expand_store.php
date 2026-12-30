<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ينقل السلة والمفضلة والعناوين من بيانات الحساب القديمة إلى جداول مستقلة
     * يضيف جداول التقييمات والإشعارات والدفع والكوبونات والإعلانات والاستعادة
     */
    public function up(): void
    {
        foreach ([
            'favorites',
            'cart_items',
            'reviews',
            'addresses',
            'notifications',
            'recovery_codes',
        ] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) use ($tableName) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamps();
                if (in_array($tableName, ['favorites', 'cart_items', 'reviews'])) {
                    $table->string('product_id');
                    $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
                    if ($tableName === 'cart_items') {
                        $table->string('size');
                        $table->unsignedInteger('quantity');
                        $table->unique(['user_id', 'product_id', 'size']);
                    } else {
                        $table->unique(['user_id', 'product_id']);
                    }
                }
                if ($tableName === 'addresses') {
                    $table->text('address');
                    $table->integer('position');
                }
                if ($tableName === 'reviews') {
                    $table->unsignedTinyInteger('stars');
                    $table->text('body');
                }
                if ($tableName === 'notifications') {
                    $table->string('title');
                    $table->string('body');
                    $table->unsignedBigInteger('order_id')->nullable();
                    $table->timestamp('read_at')->nullable();
                }
                if ($tableName === 'recovery_codes') {
                    $table->unique('user_id');
                    $table->string('digest');
                    $table->string('ticket')->nullable();
                    $table->integer('attempts')->default(0);
                    $table->timestamp('expires_at');
                }
            });
        }
        Schema::table('users', fn (Blueprint $table) => $table->longText('avatar')->nullable());
        Schema::create('coupons', function (Blueprint $table) {
            $table->string('code')->primary();
            $table->unsignedInteger('amount');
            $table->boolean('active')->default(true);
        });
        DB::table('coupons')->insert(['code' => 'LUMO8', 'amount' => 8]);
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            foreach (['label', 'title', 'subtitle', 'image', 'category'] as $field) {
                $table->string($field);
            }
        });
        $banners = [
            ['Winter / Vol. 01', "The new\nneutrals", "Quiet tones.\nStrong silhouettes.", 'edit', 'All'],
            ['The weekend edit', "Off-duty\nessentials", "Relaxed pieces.\nEveryday ease.", 'street', 'Clothes'],
            ['Finishing touches', "Small\nstatements", "The details make\nthe outfit.", 'detail', 'Accessories'],
        ];
        foreach ($banners as [$label, $title, $subtitle, $image, $category]) {
            DB::table('banners')->insert(compact('label', 'title', 'subtitle', 'image', 'category'));
        }

        DB::transaction(function () {
            foreach (DB::table('shopping_states')->get() as $shoppingState) {
                $details = json_decode($shoppingState->details, true, flags: JSON_THROW_ON_ERROR);
                $rowDefaults = [
                    'user_id' => $shoppingState->user_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                foreach ($details['saved'] ?? [] as $productId) {
                    DB::table('favorites')->insert($rowDefaults + ['product_id' => $productId]);
                }

                foreach ($details['bag'] ?? [] as $cartKey => $quantity) {
                    [$productId, $size] = explode('/', $cartKey, 2);
                    DB::table('cart_items')->insert($rowDefaults + [
                        'product_id' => $productId,
                        'size' => $size,
                        'quantity' => $quantity,
                    ]);
                }

                foreach ($details['addresses'] ?? [] as $position => $address) {
                    DB::table('addresses')->insert($rowDefaults + ['position' => $position, 'address' => $address]);
                }

                unset($details['bag'], $details['saved'], $details['addresses']);
                DB::table('shopping_states')->where('user_id', $shoppingState->user_id)->update(['details' => json_encode($details, JSON_THROW_ON_ERROR)]);
            }
        });
    }

    /**
     * يعيد السلة والمفضلة والعناوين إلى حالة التسوق ثم يحذف الجداول المضافة
     */
    public function down(): void
    {
        foreach (DB::table('shopping_states')->get() as $shoppingState) {
            $details = json_decode($shoppingState->details, true);
            $userRows = fn (string $tableName) => DB::table($tableName)->where('user_id', $shoppingState->user_id);
            $details['saved'] = $userRows('favorites')->pluck('product_id');
            $details['addresses'] = $userRows('addresses')->orderBy('position')->pluck('address');
            $details['bag'] = [];
            foreach ($userRows('cart_items')->get() as $cartItem) {
                $details['bag'][$cartItem->product_id.'/'.$cartItem->size] = $cartItem->quantity;
            }
            DB::table('shopping_states')->where('user_id', $shoppingState->user_id)->update(['details' => json_encode($details)]);
        }
        foreach ([
            'payments',
            'coupons',
            'banners',
            'reviews',
            'favorites',
            'cart_items',
            'addresses',
            'notifications',
            'recovery_codes',
        ] as $tableName) {
            Schema::dropIfExists($tableName);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('avatar'));
    }
};
