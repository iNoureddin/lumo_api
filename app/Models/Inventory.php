<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

class Inventory
{
    /**
     * يبني مفتاح السلة من معرّف المنتج والمقاس واللون
     * يتجاهل اللون الفارغ لتبقى مفاتيح السلال القديمة صالحة
     */
    public static function key(string $productId, string $size, string $color): string
    {
        return $productId.'/'.$size.($color === '' ? '' : '/'.$color);
    }

    /**
     * يبحث في المخزون عن المقاس واللون المختارين
     * يستخدم اللون الأساسي للمنتج إذا لم يحدّد المستخدم لونًا
     */
    public static function variant(Product $product, string $size, string $color = ''): ProductVariant
    {
        $selectedColor = $color === '' ? $product->color : $color;
        $variant = $product->variants->first(fn ($option) => $option->size === $size && $option->color === $selectedColor);
        abort_unless($variant, 422, 'Invalid size or color.');

        return $variant;
    }

    /**
     * يخصم الكمية المباعة أو يعيد الكمية الملغاة إلى مخزون الخيار والمنتج معًا
     * إذا عاد الخيار بعد نفاده، يرسل تنبيهًا للمشتركين
     */
    public static function adjust(Product $product, ProductVariant $variant, int $stockChange): void
    {
        abort_if($variant->stock + $stockChange < 0, 409, 'Insufficient stock for this size and color.');
        $previousStock = $variant->stock;
        $variant->stock += $stockChange;
        $variant->save();
        $product->stock += $stockChange;
        $product->version++;
        $product->save();
        if ($previousStock === 0 && $variant->stock > 0) {
            self::notifyAvailable($product, $variant);
        }
    }

    /**
     * ينبّه من ينتظرون هذا اللون والمقاس ثم يحذف اشتراكاتهم حتى لا يتكرر التنبيه
     */
    public static function notifyAvailable(Product $product, ProductVariant $variant): void
    {
        $stockAlerts = DB::table('stock_alerts')->where('variant_id', $variant->id);
        foreach ($stockAlerts->pluck('user_id') as $userId) {
            ShoppingState::notifyCustomer(
                $userId,
                'Back in stock',
                $product->name.' · '.$variant->color.' / '.$variant->size,
                productId: $product->id
            );
        }
        $stockAlerts->delete();
    }
}
