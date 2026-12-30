<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShoppingState;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    /**
     * يجلب طلبات المستخدم مع بنود كل طلب، ويعرض أحدث الطلبات أولًا
     */
    public function index(Request $request): Collection
    {
        return Order::with('items')->where('user_id', $request->user()->id)->latest('id')->get();
    }

    /**
     * يحوّل السلة إلى طلب ويخصم المخزون ويفرغ السلة في معاملة واحدة
     * إذا تغيّر السعر يُلغى الحفظ، وإذا تكرّر معرّف المحاولة يُعاد الطلب السابق
     */
    public function store(Request $request): JsonResponse|array
    {
        $validated = $request->validate([
            'revision' => 'required|integer|min:0',
            'request_id' => 'required|string|max:64',
            'expected_total' => 'required|integer|min:1',
        ]);
        $userId = $request->user()->id;

        return DB::transaction(function () use ($validated, $userId) {
            $shoppingState = ShoppingState::lockForUpdate()->findOrFail($userId);
            $existingOrder = Order::where('user_id', $userId)
                ->where('request_id', $validated['request_id'])
                ->first();

            if ($existingOrder) {
                return ['order' => $existingOrder->load('items'), 'revision' => $shoppingState->revision];
            }

            abort_if($shoppingState->revision !== (int) $validated['revision'], 409, 'Stale cart.');
            $details = $shoppingState->snapshot();
            abort_if(empty($details['bag']) || empty($details['addresses']), 422, 'Add products and a delivery address.');

            $subtotal = 0;
            $orderItems = [];
            ksort($details['bag']);
            foreach ($details['bag'] as $cartKey => $quantity) {
                [$productId, $size, $color] = array_pad(explode('/', $cartKey, 3), 3, '');
                $product = Product::lockForUpdate()->findOrFail($productId);
                $variant = Inventory::variant($product, $size, $color);
                Inventory::adjust($product, $variant, -$quantity);

                $orderItems[] = [
                    'product_id' => $productId,
                    'size' => $size,
                    'color' => $color,
                    'quantity' => $quantity,
                    'unit_price' => $product->price,
                ];
                $subtotal += $quantity * $product->price;
            }

            $shipping = 6;
            $discount = in_array('coupon', $details['settings'], true) ? ShoppingState::coupon() : 0;
            $total = $subtotal + $shipping - $discount;
            abort_if($total !== (int) $validated['expected_total'], 409, 'Price changed. Refresh the catalog.');

            $order = Order::create(compact('subtotal', 'shipping', 'discount', 'total') + [
                'user_id' => $userId,
                'request_id' => $validated['request_id'],
                'address' => $details['addresses'][0],
                'payment' => in_array('cash', $details['settings'], true) ? 'Cash on delivery' : 'Visa ending in 4242',
            ]);
            $order->items()->createMany($orderItems);

            $details['bag'] = [];
            $details['settings'] = array_values(array_diff($details['settings'], ['coupon']));
            $shoppingState->replace($details);
            $shoppingState->notifyOrder($order->refresh());

            return response()->json([
                'order' => $order->refresh()->load('items'),
                'revision' => $shoppingState->revision,
            ], 201);
        }, 3);
    }

    /**
     * يلغي الطلب قبل الشحن ويعيد الكميات إلى المخزون ويحدّث حالة الدفع
     * إذا كان الطلب ملغى مسبقًا، يعيده دون زيادة المخزون مرة أخرى
     */
    public function cancel(Request $request, int $orderId): Order
    {
        return DB::transaction(function () use ($request, $orderId) {
            $order = Order::where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($orderId);
            if ($order->status === 'Cancelled') {
                return $order;
            }
            abort_if($order->status !== 'Processing', 409, 'Order cannot be cancelled.');

            foreach ($order->items as $orderItem) {
                $product = Product::lockForUpdate()->findOrFail($orderItem->product_id);
                $variant = Inventory::variant($product, $orderItem->size, $orderItem->color);
                Inventory::adjust($product, $variant, $orderItem->quantity);
            }
            $order->update(['status' => 'Cancelled']);

            DB::table('payments')->where('order_id', $orderId)->update(['status' => 'cancelled', 'updated_at' => now()]);
            ShoppingState::forUser($request->user()->id)->notifyOrder($order);

            return $order;
        }, 3);
    }
}
