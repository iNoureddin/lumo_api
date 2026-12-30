<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShoppingState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminController extends Controller
{
    /**
     * يعرض نموذج تسجيل الدخول إلى لوحة الإدارة
     */
    public function login(): View
    {
        return view('admin', ['screen' => 'login']);
    }

    /**
     * يتحقق من كلمة المرور وصلاحية المدير ثم يجدّد الجلسة ويفتح اللوحة
     */
    public function authenticate(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);
        $credentials['email'] = strtolower($credentials['email']);
        if (! Auth::attempt($credentials + ['is_manager' => true])) {
            throw ValidationException::withMessages(['email' => 'Check your manager email and password.']);
        }
        $request->session()->regenerate();

        return to_route('admin.index');
    }

    /**
     * ينهي جلسة الموظف ويعيده إلى صفحة الدخول الخاصة بالإدارة أو التوصيل
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route($request->routeIs('delivery.logout') ? 'delivery.login' : 'admin.login');
    }

    /**
     * يعرض المنتجات الأحدث تعديلًا مع صفحة من أحدث الطلبات وبنودها
     */
    public function index(): View
    {
        $products = Product::latest('updated_at')->get()->keyBy('id');

        return view('admin', [
            'screen' => 'home',
            'products' => $products,
            'orders' => Order::with('items')->latest('id')->paginate(20),
        ]);
    }

    /**
     * يفتح نموذج إنشاء منتج، أو يملأ النموذج ببيانات المنتج المطلوب تعديله
     */
    public function editor(?Product $product = null): View
    {
        return view('admin', ['screen' => 'editor', 'product' => $product]);
    }

    /**
     * يعرض صورة المنتج من التخزين المحلي ويسمح للمتصفح بتخزينها مؤقتًا ليوم واحد
     */
    public function image(string $file): BinaryFileResponse
    {
        $imagePath = Storage::disk('local')->path('products/'.$file);
        abort_unless(is_file($imagePath), 404);

        return response()->file($imagePath, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public,max-age=86400',
        ]);
    }

    /**
     * يفحص بيانات المنتج والصورة ويحفظ مخزون كل مقاس ولون
     * يرفض الحفظ إذا تغيّر المخزون منذ فتح النموذج
     * ينبّه المشتركين عند عودة خيار نفد سابقًا
     */
    public function save(Request $request, ?Product $product = null): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'category' => [
                'required',
                'string',
                'max:60',
                'not_regex:~[/\\\\]~',
            ],
            'description' => 'required|string|max:2000',
            'size_guide' => 'nullable|string|max:2000',
            'price' => 'required|integer|min:1|max:100000',
            'old' => 'nullable|integer|gt:price|max:1000000',
            'image' => [
                $product ? 'nullable' : 'required',
                'image',
                'mimes:jpg,jpeg,webp,png',
                'max:2048',
                'dimensions:max_width=4096,max_height=4096',
            ],
            'version' => [$product ? 'required' : 'nullable', 'integer', 'min:0'],
            'variants' => 'required|array|min:1|max:100',
            'variants.*' => 'array:color,size,stock',
            'variants.*.color' => ['required', 'string', 'max:64', 'not_regex:~/~'],
            'variants.*.size' => ['required', 'string', 'max:32', 'not_regex:~/~'],
            'variants.*.stock' => 'required|integer|min:0|max:99999',
        ]);

        $submittedVariants = collect($validated['variants'])->values();
        $uniqueVariants = $submittedVariants->unique(
            fn ($variantData) => Str::lower($variantData['color'].'/'.$variantData['size'])
        );
        if ($uniqueVariants->count() !== $submittedVariants->count()) {
            throw ValidationException::withMessages(['variants' => 'Each color and size must be unique.']);
        }

        $imagePath = $request->file('image')?->store('products', 'local');
        if ($imagePath === false) {
            throw ValidationException::withMessages(['image' => 'Unable to store photo.']);
        }

        try {
            DB::transaction(function () use ($product, $validated, $submittedVariants, $imagePath) {
                $currentProduct = $product ? Product::lockForUpdate()->findOrFail($product->id) : new Product([
                    'id' => (string) Str::ulid(),
                    'rating' => 0,
                    'color' => $submittedVariants->first()['color'],
                ]);
                if ($product && (int) $validated['version'] !== (int) $currentProduct->version) {
                    throw ValidationException::withMessages(['version' => 'Inventory changed. Reopen this product to load the latest quantities.']);
                }

                $existingVariants = $product
                    ? $currentProduct->variants->keyBy(fn ($variant) => $variant->color.'/'.$variant->size)
                    : collect();
                $submittedKeys = $submittedVariants->map(fn ($variantData) => $variantData['color'].'/'.$variantData['size']);
                if ($existingVariants->keys()->diff($submittedKeys)->isNotEmpty()) {
                    throw ValidationException::withMessages(['variants' => 'Set the stock of existing options to zero to retire them.']);
                }

                $currentProduct->fill(collect($validated)->only([
                    'name',
                    'category',
                    'description',
                    'price',
                    'size_guide',
                ])->all());
                $currentProduct->sizes = $submittedVariants->pluck('size')->uniqueStrict()->values()->all();
                $currentProduct->stock = $submittedVariants->sum('stock');
                $currentProduct->old = $validated['old'] ?? 0;
                $currentProduct->version = ($currentProduct->version ?? 0) + 1;
                if ($imagePath) {
                    $currentProduct->image_path = basename($imagePath);
                }
                $currentProduct->save();

                foreach ($submittedVariants as $variantData) {
                    $variant = $existingVariants->get($variantData['color'].'/'.$variantData['size']);
                    if (! $variant) {
                        $currentProduct->variants()->create($variantData);

                        continue;
                    }
                    $isBackInStock = $variant->stock === 0 && $variantData['stock'] > 0;
                    $variant->update(['stock' => $variantData['stock']]);
                    if ($isBackInStock) {
                        Inventory::notifyAvailable($currentProduct, $variant);
                    }
                }
            }, 3);
        } catch (\Throwable $exception) {
            if ($imagePath) {
                Storage::disk('local')->delete($imagePath);
            }
            throw $exception;
        }
        if ($imagePath && $product?->image_path) {
            Storage::disk('local')->delete('products/'.$product->image_path);
        }

        return to_route('admin.index')->with('notice', 'Product saved.');
    }

    /**
     * ينقل الطلب من التجهيز إلى الشحن ثم إلى التسليم
     * يُبلغ المشتري بالتغيير إذا فعّل إشعارات الطلبات
     */
    public function status(Request $request, Order $order): RedirectResponse
    {
        $request->validate(['status' => 'required|in:Shipped,Delivered']);
        DB::transaction(function () use ($request, $order) {
            $currentOrder = Order::lockForUpdate()->findOrFail($order->id);
            $nextStatus = ['Processing' => 'Shipped', 'Shipped' => 'Delivered'];
            abort_unless(($nextStatus[$currentOrder->status] ?? null) === $request->status, 409, 'This order has already changed.');
            $currentOrder->update(['status' => $request->status]);
            ShoppingState::forUser($currentOrder->user_id)->notifyOrder($currentOrder);
        }, 3);

        return to_route('admin.index')->with('notice', 'Order updated.');
    }
}
