<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShoppingState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ShoppingController extends Controller
{
    /**
     * يعيد للتطبيق بيانات الحساب والسلة والعناوين والطلبات عند فتح المتجر
     * تشمل الاستجابة معرّفات السجلات ورقم النسخة اللازمين لمزامنة التعديلات
     */
    public function show(Request $request): array
    {
        $user = $request->user();
        $shoppingState = ShoppingState::firstOrCreate(['user_id' => $user->id], ['details' => []])->refresh();

        return [
            'push_app_id' => config('services.onesignal.key') ? config('services.onesignal.id') : null,
            'alert_ids' => $shoppingState->rows('stock_alerts')->pluck('variant_id'),
            'user' => $user,
            'avatar' => $user->avatar,
            'cart_rows' => $shoppingState->rows('cart_items')->get(),
            'address_rows' => $shoppingState->rows('addresses')->orderBy('position')->get(),
            'revision' => $shoppingState->revision,
            'details' => (object) $shoppingState->snapshot(),
            'orders' => Order::with('items')->where('user_id', $user->id)->latest('id')->get(),
        ];
    }

    /**
     * يتحقق من بيانات الحساب والسلة والعناوين المرسلة دفعة واحدة
     * يحفظ التعديلات عند تطابق النسختين ويعيد رقم النسخة الجديدة
     *
     * @return array{revision: int}
     */
    public function update(Request $request): array
    {
        $user = $request->user();
        $request->merge(['email' => strtolower($request->string('email'))]);
        $validated = $request->validate([
            'revision' => 'required|integer|min:0',
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:254', Rule::unique('users')->ignore($user)],
            'phone' => 'nullable|string|max:50',
            'bag' => 'present|array|max:60',
            'bag.*' => 'integer|min:1|max:99',
            'saved' => 'present|array|max:100',
            'saved.*' => 'string|distinct|exists:products,id',
            'settings' => 'present|array|max:30',
            'settings.*' => 'string|max:40',
            'addresses' => 'present|array|max:20',
            'addresses.*' => 'string|max:600',
            'history' => 'sometimes|array|max:100',
            'history.*' => 'string|max:200',
        ]);

        foreach ($validated['addresses'] as $address) {
            abort_unless(substr_count($address, "\n") === 3, 422, 'Incomplete address.');
        }

        foreach ($validated['bag'] as $cartKey => $quantity) {
            [$productId, $size, $color] = array_pad(explode('/', $cartKey, 3), 3, '');
            $product = Product::find($productId);
            abort_unless(
                $product && $color !== $product->color && Inventory::key($productId, $size, $color) === $cartKey,
                422,
                'Invalid product or color.'
            );
            abort_if(Inventory::variant($product, $size, $color)->stock < $quantity, 409, 'Insufficient stock.');
        }

        return DB::transaction(function () use ($validated, $user) {
            $shoppingState = ShoppingState::lockForUpdate()->findOrFail($user->id);
            abort_if($shoppingState->revision !== (int) $validated['revision'], 409, 'Store changed. Sign in again to refresh.');
            $user->update(['name' => $validated['name'], 'email' => strtolower($validated['email'])]);
            unset($validated['name'], $validated['email'], $validated['revision']);
            $shoppingState->replace($validated);

            return ['revision' => $shoppingState->revision];
        });
    }
}
