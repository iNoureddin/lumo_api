<?php

namespace App\Models;

use App\Jobs\SendStorePush;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ShoppingState extends Model
{
    protected $guarded = [];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $casts = ['details' => 'array', 'revision' => 'integer'];

    /**
     * يجلب حالة التسوق الخاصة بالمستخدم وينشئها عند أول استخدام
     */
    public static function forUser(int $userId): self
    {
        self::firstOrCreate(['user_id' => $userId], ['details' => []]);

        return self::lockForUpdate()->findOrFail($userId);
    }

    /**
     * يجهّز استعلامًا يقتصر على سجلات صاحب حالة التسوق في الجدول المحدد
     */
    public function rows(string $table): Builder
    {
        return DB::table($table)->where('user_id', $this->user_id);
    }

    /**
     * يجمع المفضلة والعناوين والسلة والإعدادات بالشكل الذي يقرأه التطبيق
     * يمثّل مفتاح كل عنصر المنتج والمقاس واللون، وتمثّل قيمته الكمية
     */
    public function snapshot(): array
    {
        $details = $this->details;
        $details['saved'] = $this->rows('favorites')->orderBy('id')->pluck('product_id')->all();
        $details['addresses'] = $this->rows('addresses')->orderBy('position')->pluck('address')->all();
        $details['bag'] = [];
        foreach ($this->rows('cart_items')->get() as $cartItem) {
            $cartKey = Inventory::key($cartItem->product_id, $cartItem->size, $cartItem->color ?? '');
            $details['bag'][$cartKey] = $cartItem->quantity;
        }
        $details['settings'] ??= ['updates'];

        return $details;
    }

    /**
     * يقارن البيانات الجديدة بالحالة المحفوظة ويستبدل القوائم التي تغيّرت فقط
     * يحفظ بقية الإعدادات ويرفع رقم النسخة حتى يكتشف التطبيق التعديلات المتزامنة
     *
     * @param  array{saved: list<string>, addresses: list<string>, bag: array<string, int>, settings: list<string>, phone?: string|null, history?: list<string>}  $newDetails
     */
    public function replace(array $newDetails): void
    {
        $rowDefaults = ['user_id' => $this->user_id, 'created_at' => now(), 'updated_at' => now()];
        $previousDetails = $this->snapshot();

        if ($previousDetails['saved'] !== $newDetails['saved']) {
            $this->rows('favorites')->delete();
            foreach ($newDetails['saved'] as $productId) {
                DB::table('favorites')->insert($rowDefaults + ['product_id' => $productId]);
            }
        }

        if ($previousDetails['addresses'] !== $newDetails['addresses']) {
            $this->rows('addresses')->delete();
            foreach ($newDetails['addresses'] as $position => $address) {
                DB::table('addresses')->insert($rowDefaults + ['address' => $address, 'position' => $position]);
            }
        }

        if ($previousDetails['bag'] !== $newDetails['bag']) {
            $this->rows('cart_items')->delete();
            foreach ($newDetails['bag'] as $cartKey => $quantity) {
                [$productId, $size, $color] = array_pad(explode('/', $cartKey, 3), 3, '');
                DB::table('cart_items')->insert($rowDefaults + [
                    'product_id' => $productId,
                    'size' => $size,
                    'color' => $color,
                    'quantity' => $quantity,
                ]);
            }
        }

        unset($newDetails['saved'], $newDetails['addresses'], $newDetails['bag']);
        $this->details = $newDetails;
        $this->revision++;
        $this->save();
    }

    /**
     * يرسل حالة الطلب لصاحبه إذا كان قد فعّل إشعارات الطلبات
     */
    public function notifyOrder(Order $order): void
    {
        if (! in_array('updates', $this->details['settings'] ?? ['updates'], true)) {
            return;
        }
        self::notifyCustomer($this->user_id, 'Order #LM-'.$order->id, $order->status, $order->id);
    }

    /**
     * يحفظ الإشعار في حساب المستخدم
     * يجدول إرساله للهاتف بعد نجاح الحفظ إذا كانت الخدمة مهيأة
     */
    public static function notifyCustomer(
        int $userId,
        string $title,
        string $body,
        ?int $orderId = null,
        ?string $productId = null
    ): void {
        $notificationId = DB::table('notifications')->insertGetId([
            'user_id' => $userId,
            'order_id' => $orderId,
            'product_id' => $productId,
            'title' => $title,
            'body' => $body,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if (config('services.onesignal.key') && config('services.onesignal.id')) {
            SendStorePush::dispatch($notificationId)->afterCommit();
        }
    }

    /**
     * يعيد قيمة الخصم أو صفرًا إذا كان الكوبون مفقودًا أو معطّلًا
     */
    public static function coupon(): int
    {
        return (int) DB::table('coupons')->where(['active' => true, 'code' => 'LUMO8'])->value('amount');
    }
}
