<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ActivityController extends Controller
{
    /**
     * يجهّز استعلام الإشعارات مع تقييده بحساب المستخدم الحالي
     */
    private function mine(Request $request): Builder
    {
        return DB::table('notifications')->where('user_id', $request->user()->id);
    }

    /**
     * يعرض إشعارات المستخدم من الأحدث إلى الأقدم
     */
    public function notifications(Request $request): Collection
    {
        return $this->mine($request)->latest('id')->get();
    }

    /**
     * يسجّل وقت قراءة إشعار واحد أو كل الإشعارات، ويحتفظ بوقت القراءة الأول
     */
    public function read(Request $request, ?int $notificationId = null): Response
    {
        $notificationsQuery = $this->mine($request);
        if ($notificationId !== null) {
            $notificationsQuery->where('id', $notificationId);
            $notificationsQuery->firstOrFail();
        }
        $notificationsQuery->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    /**
     * يحذف الإشعار من حساب صاحبه ويعيد خطأ إذا تعذّر العثور عليه ضمن هذا الحساب
     */
    public function delete(Request $request, int $notificationId): Response
    {
        abort_unless($this->mine($request)->where('id', $notificationId)->delete(), 404);

        return response()->noContent();
    }

    /**
     * يجلب طلبًا واحدًا مع بنوده بشرط أن يكون الطلب للمستخدم الحالي
     */
    public function order(Request $request, int $orderId): Order
    {
        return Order::with('items')->where('user_id', $request->user()->id)->findOrFail($orderId);
    }

    /**
     * يعرض حالة الطلب ووقت تحديثه ومراحل تتبّعه حتى التسليم أو الإلغاء
     */
    public function tracking(Request $request, int $orderId): array
    {
        $order = $this->order($request, $orderId);

        return [
            'status' => $order->status,
            'updated_at' => $order->updated_at,
            'steps' => $order->status === 'Cancelled' ? ['Pending', 'Cancelled'] : ['Pending', 'Processing', 'Shipped', 'Delivered'],
        ];
    }

    /**
     * يسجّل الدفع عند الاستلام أو الدفع التجريبي مرة واحدة لكل طلب
     */
    public function payment(Request $request): ?object
    {
        $request->validate(['order_id' => 'required|integer']);

        return DB::transaction(function () use ($request) {
            $order = Order::where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($request->order_id);
            abort_if($order->status === 'Cancelled', 409, 'Order cancelled.');
            $paymentStatus = $order->payment === 'Cash on delivery' ? 'due_on_delivery' : 'simulation_only';
            DB::table('payments')->insertOrIgnore([
                'order_id' => $order->id,
                'amount' => $order->total,
                'status' => $paymentStatus,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return DB::table('payments')->where('order_id', $order->id)->first();
        });
    }

    /**
     * يعرض سجل الدفع ويوضّح أن العملية تجريبية ولم تُحصّل أي أموال
     */
    public function verify(Request $request, int $paymentId): array
    {
        $payment = DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.user_id', $request->user()->id)
            ->where('payments.id', $paymentId)
            ->firstOrFail(['payments.*']);

        return ['payment' => $payment, 'paid' => false, 'mode' => 'demo'];
    }
}
