<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * يقرأ المنتجات من ملف البيانات ويضيف الناقص منها فقط
     * إذا لم تكن للمنتج خيارات، يوزّع مخزونه بالتساوي على المقاسات
     * يمنح المقاسات الأولى أي قطع متبقية بعد القسمة
     */
    public function run(): void
    {
        $productsJson = file_get_contents(database_path('products.json'));
        $products = json_decode($productsJson, true, flags: JSON_THROW_ON_ERROR);

        foreach ($products as $productData) {
            $product = Product::firstOrCreate(['id' => $productData['id']], $productData);
            if ($product->variants->isEmpty()) {
                $sizeCount = count($product->sizes);
                foreach ($product->sizes as $sizeIndex => $size) {
                    $stockPerSize = intdiv($product->stock, $sizeCount);
                    $getsExtraUnit = $sizeIndex < $product->stock % $sizeCount;
                    $product->variants()->create([
                        'size' => $size,
                        'color' => $product->color,
                        'stock' => $stockPerSize + (int) $getsExtraUnit,
                    ]);
                }
            }
        }
    }
}
