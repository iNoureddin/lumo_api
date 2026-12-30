<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AlertsController extends Controller
{
    /**
     * يسجّل رغبة المستخدم في معرفة موعد عودة مقاس ولون نفدا من المخزون
     */
    public function subscribe(Request $request, ProductVariant $variant): Response
    {
        DB::transaction(function () use ($request, $variant) {
            Product::without('variants')->lockForUpdate()->findOrFail($variant->product_id);
            abort_if($variant->refresh()->stock > 0, 409, 'This item is available. Refresh the product.');
            DB::table('stock_alerts')->insertOrIgnore([
                'user_id' => $request->user()->id,
                'variant_id' => $variant->id,
            ]);
        }, 3);

        return response()->noContent();
    }

    /**
     * يلغي تنبيه عودة هذا الخيار للمستخدم الحالي وحده
     */
    public function unsubscribe(Request $request, ProductVariant $variant): Response
    {
        DB::table('stock_alerts')->where([
            'user_id' => $request->user()->id,
            'variant_id' => $variant->id,
        ])->delete();

        return response()->noContent();
    }

    /**
     * يربط اشتراك إشعارات الهاتف برمز الدخول الحالي
     * يلغي الربط إذا أرسل التطبيق معرّف اشتراك بلا قيمة
     */
    public function device(Request $request): Response
    {
        $validated = $request->validate(['subscription_id' => 'present|nullable|uuid']);
        $user = $request->user();
        $accessTokenId = $user->currentAccessToken()->id;
        DB::transaction(function () use ($user, $validated, $accessTokenId) {
            DB::table('push_devices')->where('token_id', $accessTokenId)->delete();
            if ($validated['subscription_id']) {
                DB::table('push_devices')->updateOrInsert($validated, [
                    'user_id' => $user->id,
                    'token_id' => $accessTokenId,
                ]);
            }
        });

        return response()->noContent();
    }
}
