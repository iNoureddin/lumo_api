<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DeliveryController extends Controller
{
    /**
     * يعرض صفحة دخول موظفي التوصيل دون عرض بيانات الطلبات
     */
    public function login(): View
    {
        return view('delivery', ['orders' => null]);
    }

    /**
     * يتحقق من بيانات الدخول وصلاحية التوصيل أو الإدارة، ثم يبدأ جلسة الموظف
     */
    public function authenticate(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => 'required|email|max:254',
            'password' => 'required|string|max:72',
        ]);
        $credentials['email'] = strtolower($credentials['email']);

        if (! Auth::attempt($credentials + [fn ($query) => $query->where(fn ($roleQuery) => $roleQuery
            ->where('is_delivery', true)->orWhere('is_manager', true))])) {
            throw ValidationException::withMessages(['email' => 'Check your delivery email and password.']);
        }

        $request->session()->regenerate();

        return to_route('delivery.index');
    }

    /**
     * يتحقق من صلاحية الموظف ثم يعرض الطلبات المشحونة مع تفاصيلها
     * يبدأ بالطلبات الأقدم
     */
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            return to_route('delivery.login');
        }
        abort_unless($user->is_delivery || $user->is_manager, 403);

        $orders = Order::with('items')->where('status', 'Shipped')->oldest('id')->paginate(20);
        $productIds = $orders->getCollection()->flatMap(fn (Order $order) => $order->items->pluck('product_id'))->unique();
        $products = Product::whereIn('id', $productIds)->get(['id', 'name', 'color'])->keyBy('id');

        return view('delivery', compact('orders', 'products'));
    }
}
