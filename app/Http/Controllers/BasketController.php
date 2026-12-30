<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShoppingState;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BasketController extends Controller
{
    /**
     * يجلب حالة التسوق للمستخدم الذي أرسل الطلب باستخدام هويته من جلسة الدخول
     */
    private function state(Request $request): ShoppingState
    {
        return ShoppingState::forUser($request->user()->id);
    }

    /**
     * ينفّذ التعديل المطلوب ويحفظ رقم النسخة الجديد في معاملة واحدة
     * إذا أرسل التطبيق نسخة قديمة، يرفض التعديل حتى يعيد التطبيق تحميل البيانات
     *
     * @return array{revision: int, data: mixed}
     */
    private function change(Request $request, callable $applyChange): array
    {
        return DB::transaction(function () use ($request, $applyChange) {
            $shoppingState = $this->state($request);
            $isOutdated = $request->has('revision') && $request->integer('revision') !== $shoppingState->revision;
            abort_if($isOutdated, 409, 'Store changed. Sign in again to refresh.');

            $updatedData = $applyChange($shoppingState);
            $shoppingState->revision++;
            $shoppingState->save();

            return ['revision' => $shoppingState->revision, 'data' => $updatedData];
        }, 3);
    }

    /**
     * يجهّز رقم المستخدم ووقتي الإنشاء والتحديث لإضافتها إلى السجلات الجديدة
     */
    private function values(ShoppingState $shoppingState): array
    {
        return ['user_id' => $shoppingState->user_id, 'created_at' => now(), 'updated_at' => now()];
    }

    /**
     * يعيد معرّفات المنتجات التي أضافها المستخدم إلى المفضلة بترتيب إضافتها
     */
    public function favorites(Request $request): Collection
    {
        return $this->state($request)->rows('favorites')->orderBy('id')->pluck('product_id');
    }

    /**
     * يتأكد من وجود المنتج ويضيفه إلى المفضلة مرة واحدة حتى لو تكرر الطلب
     */
    public function favorite(Request $request): array
    {
        $validated = $request->validate(['product_id' => 'required|string|exists:products,id']);

        return $this->change($request, function (ShoppingState $shoppingState) use ($validated) {
            DB::table('favorites')->insertOrIgnore($validated + $this->values($shoppingState));
        });
    }

    /**
     * يحذف المنتج من مفضلة المستخدم الحالي فقط
     */
    public function unfavorite(Request $request, string $productId): array
    {
        return $this->change($request, fn (ShoppingState $shoppingState) => $shoppingState
            ->rows('favorites')
            ->where('product_id', $productId)
            ->delete()
        );
    }

    /**
     * يجمع كل عنصر في السلة مع سعر المنتج ومخزون اللون والمقاس المختارين
     * اللون الفارغ في السلة يعني لون المنتج الأساسي
     * يحسب المجموع ثم يضيف الشحن ويطرح الخصم إن وُجد
     *
     * @return array{items: Collection, subtotal: int, shipping: int, discount: int, total: int}
     */
    private function cartData(ShoppingState $shoppingState): array
    {
        $items = $shoppingState->rows('cart_items')
            ->join('products', 'products.id', '=', 'cart_items.product_id')
            ->join('product_variants as variants', function ($join) {
                $join->on('variants.product_id', '=', 'cart_items.product_id')
                    ->on('variants.size', '=', 'cart_items.size')
                    ->whereRaw("variants.color = coalesce(nullif(cart_items.color, ''), products.color)");
            })->get([
                'cart_items.id',
                'cart_items.product_id',
                'cart_items.size',
                'cart_items.color',
                'quantity',
                'price',
                'variants.stock',
            ]);

        $subtotal = $items->sum(fn ($cartItem) => $cartItem->quantity * $cartItem->price);
        $shipping = $subtotal ? 6 : 0;
        $discount = $subtotal && in_array('coupon', $shoppingState->details['settings'] ?? []) ? ShoppingState::coupon() : 0;
        $total = $subtotal + $shipping - $discount;

        return compact('items', 'subtotal', 'shipping', 'discount', 'total');
    }

    /**
     * يعيد عناصر سلة المستخدم الحالية مع تفاصيل السعر والشحن والخصم
     */
    public function cart(Request $request): array
    {
        return $this->cartData($this->state($request));
    }

    /**
     * يتحقّق من أن الكمية بين قطعة واحدة وتسع وتسعين قطعة
     * يتأكد من توفر الكمية المطلوبة للمقاس واللون المختارين
     */
    private function check(Product $product, string $size, string $color, int $quantity): void
    {
        abort_unless($quantity >= 1 && $quantity <= 99, 422, 'Invalid quantity.');
        abort_if(Inventory::variant($product, $size, $color)->stock < $quantity, 409, 'Not enough stock.');
    }

    /**
     * يزيد كمية العنصر إذا تطابق المنتج والمقاس واللون
     * يضيف عنصرًا جديدًا إذا لم يجد تطابقًا
     * يفحص المخزون هنا ويترك خصم القطع لمرحلة تأكيد الطلب
     */
    public function add(Request $request): array
    {
        $validated = $request->validate([
            'product_id' => 'required|string',
            'size' => 'required|string',
            'color' => 'nullable|string|max:64',
            'quantity' => 'required|integer|between:1,99',
        ]);

        return $this->change($request, function (ShoppingState $shoppingState) use ($validated) {
            $product = Product::lockForUpdate()->findOrFail($validated['product_id']);
            $color = $validated['color'] ?? '';
            $itemAttributes = [
                'product_id' => $product->id,
                'size' => $validated['size'],
                'color' => $color === $product->color ? '' : $color,
            ];
            $existingItem = $shoppingState->rows('cart_items')->where($itemAttributes)->first();
            $newQuantity = ($existingItem->quantity ?? 0) + $validated['quantity'];
            $this->check($product, $validated['size'], $itemAttributes['color'], $newQuantity);

            if ($existingItem) {
                $shoppingState->rows('cart_items')->where('id', $existingItem->id)->update([
                    'quantity' => $newQuantity,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('cart_items')->insert($this->values($shoppingState) + $itemAttributes + ['quantity' => $newQuantity]);
            }

            return $this->cartData($shoppingState);
        });
    }

    /**
     * ينقل من طلب سابق إلى السلة ما يسمح به المخزون الحالي وحدّ الكمية
     * يعيد عدد القطع المضافة وعدد القطع التي تعذّرت إضافتها
     */
    public function reorder(Request $request, int $orderId): array
    {
        $request->validate(['revision' => 'required|integer|min:0']);

        return $this->change($request, function (ShoppingState $shoppingState) use ($orderId): array {
            $order = Order::where('user_id', $shoppingState->user_id)->with('items')->findOrFail($orderId);
            $added = 0;
            $unavailable = 0;

            foreach ($order->items->sortBy('product_id') as $orderItem) {
                $product = Product::lockForUpdate()->find($orderItem->product_id);
                $itemAttributes = $orderItem->only(['product_id', 'size', 'color']);
                $cartItem = $shoppingState->rows('cart_items')->where($itemAttributes)->first();
                $currentQuantity = $cartItem->quantity ?? 0;
                $variant = $product?->variants->first(
                    fn ($option) => $option->size === $orderItem->size
                        && $option->color === ($orderItem->color === '' ? $product->color : $orderItem->color)
                );

                $maxQuantity = min(99, $variant?->stock ?? 0);
                $remainingCapacity = $maxQuantity - $currentQuantity;
                $quantityToAdd = max(0, min($orderItem->quantity, $remainingCapacity));
                $unavailable += $orderItem->quantity - $quantityToAdd;

                if (! $quantityToAdd) {
                    continue;
                }
                if ($cartItem) {
                    $shoppingState->rows('cart_items')->where('id', $cartItem->id)->update([
                        'quantity' => $currentQuantity + $quantityToAdd,
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('cart_items')->insert($itemAttributes + $this->values($shoppingState) + ['quantity' => $quantityToAdd]);
                }
                $added += $quantityToAdd;
            }

            return $this->cartData($shoppingState) + compact('added', 'unavailable');
        });
    }

    /**
     * يضبط كمية عنصر السلة على العدد المطلوب بعد التحقق من توفره في المخزون
     */
    public function quantity(Request $request, int $cartItemId): array
    {
        $validated = $request->validate(['quantity' => 'required|integer|between:1,99']);

        return $this->change($request, function (ShoppingState $shoppingState) use ($validated, $cartItemId) {
            $cartItem = $shoppingState->rows('cart_items')->where('id', $cartItemId)->firstOrFail();
            $product = Product::lockForUpdate()->findOrFail($cartItem->product_id);
            $this->check($product, $cartItem->size, $cartItem->color, $validated['quantity']);

            $shoppingState->rows('cart_items')->where('id', $cartItemId)->update($validated + ['updated_at' => now()]);

            return $this->cartData($shoppingState);
        });
    }

    /**
     * يحذف عنصرًا واحدًا أو يفرغ السلة إذا لم يُحدّد رقم العنصر
     * يلغي الكوبون إذا أصبحت السلة فارغة
     */
    public function remove(Request $request, ?int $cartItemId = null): array
    {
        return $this->change($request, function (ShoppingState $shoppingState) use ($cartItemId) {
            $deletedCount = $shoppingState->rows('cart_items')
                ->when($cartItemId !== null, fn ($query) => $query->where('id', $cartItemId))
                ->delete();

            abort_if($cartItemId !== null && ! $deletedCount, 404);
            if (! $shoppingState->rows('cart_items')->exists()) {
                $this->couponFlag($shoppingState, false);
            }

            return $this->cartData($shoppingState);
        });
    }

    /**
     * يغيّر حالة الكوبون ويحافظ على بقية إعدادات المستخدم
     */
    private function couponFlag(ShoppingState $shoppingState, bool $applyCoupon): void
    {
        $details = $shoppingState->details;
        $details['settings'] = array_values(array_diff($details['settings'] ?? ['updates'], ['coupon']));
        if ($applyCoupon) {
            $details['settings'][] = 'coupon';
        }
        $shoppingState->details = $details;
    }

    /**
     * يفحص رمز الكوبون ويعيد قيمة الخصم إذا كان الكوبون مفعّلًا
     */
    private function amount(Request $request): int
    {
        $request->validate(['code' => 'required|string|max:32']);
        $discountAmount = ShoppingState::coupon();
        abort_unless(strtoupper($request->code) === 'LUMO8' && $discountAmount, 422, 'Invalid coupon.');

        return $discountAmount;
    }

    /**
     * يخبر التطبيق بقيمة الخصم المتاحة دون تغيير السلة
     *
     * @return array{amount: int}
     */
    public function validateCoupon(Request $request): array
    {
        return ['amount' => $this->amount($request)];
    }

    /**
     * يطبّق الكوبون على سلة فيها منتجات أو يلغي تطبيقه، ثم يعيد الإجمالي المحدّث
     */
    public function coupon(Request $request): array
    {
        $applyCoupon = ! $request->isMethod('delete');
        if ($applyCoupon) {
            $this->amount($request);
        }

        return $this->change($request, function (ShoppingState $shoppingState) use ($applyCoupon) {
            abort_if($applyCoupon && ! $shoppingState->rows('cart_items')->exists(), 422, 'Your cart is empty.');
            $this->couponFlag($shoppingState, $applyCoupon);

            return $this->cartData($shoppingState);
        });
    }

    /**
     * يجلب عناوين المستخدم مرتبة بحيث يظهر العنوان الافتراضي أولًا
     */
    private function addressesFor(ShoppingState $shoppingState): Collection
    {
        return $shoppingState->rows('addresses')->orderBy('position')->get(['id', 'address', 'position']);
    }

    /**
     * يعيد قائمة عناوين التوصيل للمستخدم المسجّل
     */
    public function addresses(Request $request): Collection
    {
        return $this->addressesFor($this->state($request));
    }

    /**
     * يضيف عنوانًا أو يعدّله أو يحذفه أو يجعله افتراضيًا حسب المسار ونوع الطلب
     * يرتّب العناوين بعد التعديل ليبقى عنوان التوصيل الافتراضي أولًا
     */
    public function address(Request $request, ?int $addressId = null): array
    {
        $makeDefault = $request->routeIs('addresses.default');
        $isDelete = $request->isMethod('delete');
        if (! $makeDefault && ! $isDelete) {
            $request->validate(['address' => 'required|string|max:600']);
            $nonEmptyLines = array_filter(explode("\n", $request->address), 'strlen');
            $hasFourLines = count($nonEmptyLines) === 4 && substr_count($request->address, "\n") === 3;
            abort_unless($hasFourLines, 422, 'Four address lines required.');
        }

        return $this->change($request, function (ShoppingState $shoppingState) use ($addressId, $makeDefault, $isDelete, $request) {
            if ($addressId !== null) {
                $shoppingState->rows('addresses')->where('id', $addressId)->firstOrFail();
            }
            if ($isDelete) {
                $shoppingState->rows('addresses')->where('id', $addressId)->delete();
            } elseif ($makeDefault) {
                $shoppingState->rows('addresses')->where('id', $addressId)->update(['position' => -1]);
            } elseif ($addressId !== null) {
                $shoppingState->rows('addresses')->where('id', $addressId)->update([
                    'address' => $request->address,
                    'updated_at' => now(),
                ]);
            } else {
                $addressCount = $shoppingState->rows('addresses')->count();
                abort_if($addressCount >= 20, 422, 'Maximum 20 addresses.');
                DB::table('addresses')->insert($this->values($shoppingState) + [
                    'address' => $request->address,
                    'position' => $request->boolean('default') ? -1 : $addressCount,
                ]);
            }

            foreach ($this->addressesFor($shoppingState) as $position => $address) {
                if ($address->position != $position) {
                    $shoppingState->rows('addresses')->where('id', $address->id)->update(['position' => $position]);
                }
            }

            return $this->addressesFor($shoppingState);
        });
    }

    /**
     * يجمع الاسم والبريد والصورة من الحساب مع رقم الهاتف من حالة التسوق
     */
    public function profile(Request $request): array
    {
        $shoppingState = $this->state($request);

        return [
            'name' => $request->user()->name,
            'email' => $request->user()->email,
            'avatar' => $request->user()->avatar,
            'phone' => $shoppingState->details['phone'] ?? '',
        ];
    }

    /**
     * يحفظ الاسم والبريد في الحساب والهاتف وسجل البحث والتفضيلات في حالة التسوق
     * يحافظ على حالة الكوبون لأن تطبيق الخصم له مسار مستقل
     */
    public function updateProfile(Request $request): array
    {
        $user = $request->user();
        if ($request->has('email')) {
            $request->merge(['email' => strtolower($request->string('email'))]);
        }
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'email' => ['sometimes', 'required', 'email', 'max:254', Rule::unique('users')->ignore($user)],
            'phone' => 'nullable|string|max:50',
            'history' => 'sometimes|array|max:100',
            'history.*' => 'required|string|max:200',
            'settings' => 'sometimes|array|max:30',
            'settings.*' => 'string|max:40',
        ]);

        return $this->change($request, function (ShoppingState $shoppingState) use ($user, $validated) {
            $user->update(array_intersect_key($validated, array_flip(['name', 'email'])));

            $details = $shoppingState->details;
            foreach (['phone', 'history', 'settings'] as $field) {
                if (array_key_exists($field, $validated)) {
                    if ($field === 'settings') {
                        $hasCoupon = in_array('coupon', $details['settings'] ?? ['updates']);
                        $validated[$field] = array_values(array_diff($validated[$field], ['coupon']));
                        if ($hasCoupon) {
                            $validated[$field][] = 'coupon';
                        }
                    }
                    $details[$field] = $validated[$field];
                }
            }
            $shoppingState->details = $details;
        });
    }

    /**
     * يتحقق من نوع الصورة وأبعادها قبل حفظها في الحساب
     * يحذف الصورة إذا أرسل التطبيق حقل الصورة بلا قيمة
     */
    public function avatar(Request $request): array
    {
        $request->validate(['avatar' => 'present|nullable|string|max:1400000']);
        if ($request->avatar !== null) {
            $imageBytes = base64_decode($request->avatar, true);
            $imageInfo = $imageBytes ? @getimagesizefromstring($imageBytes) : false;
            abort_unless(
                $imageInfo
                && in_array($imageInfo[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP])
                && max($imageInfo[0], $imageInfo[1]) <= 2048,
                422,
                'Invalid image.'
            );
        }

        return $this->change($request, function () use ($request) {
            $request->user()->forceFill(['avatar' => $request->avatar])->save();
        });
    }
}
