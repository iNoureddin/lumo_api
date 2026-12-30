<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    /**
     * يتحقق من أن موظف التوصيل يرى الطلبات المشحونة فقط مع رابط الموقع
     */
    public function test_delivery_staff_only_see_shipped_orders_with_location(): void
    {
        $customer = User::factory()->create();
        $driver = User::factory()->create(['is_delivery' => true]);
        $mapUrl = 'https://www.google.com/maps/search/?api=1&query=31.953900,35.910600';
        $orderDefaults = [
            'user_id' => $customer->id, 'payment' => 'Cash',
            'subtotal' => 20, 'discount' => 0, 'shipping' => 2, 'total' => 22,
        ];
        $shippedOrder = Order::create($orderDefaults + [
            'request_id' => 'shipped', 'status' => 'Shipped',
            'address' => "Home\nRecipient and phone\nStreet\nAmman | ".$mapUrl,
        ]);
        $shippedOrder->items()->create([
            'product_id' => 'tee',
            'size' => 'M',
            'quantity' => 1,
            'unit_price' => 20,
        ]);
        Order::create($orderDefaults + [
            'request_id' => 'processing', 'status' => 'Processing', 'address' => 'Processing street',
        ]);
        Order::create($orderDefaults + [
            'request_id' => 'delivered', 'status' => 'Delivered', 'address' => 'Delivered street',
        ]);

        $this->get('/delivery')->assertRedirect('/delivery/login');
        $this->get('/delivery/login')->assertOk()->assertSee('Delivery sign in');
        $this->post('/delivery/login', ['email' => $customer->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->actingAs($customer)->get('/delivery')->assertForbidden();
        $this->post('/delivery/login', ['email' => $driver->email, 'password' => 'password'])
            ->assertRedirect('/delivery');
        $this->get('/delivery')->assertOk()
            ->assertSee('Recipient and phone')->assertSee('Open delivery location')
            ->assertSee(e($mapUrl), false)
            ->assertDontSee('Processing street')->assertDontSee('Delivered street');
        $this->get('/admin')->assertForbidden();
        $this->post('/delivery/logout')->assertRedirect('/delivery/login');
    }

    /**
     * يختبر صلاحية المدير في إنشاء منتج ورفع صورته وعرض خياراته في المتجر
     */
    public function test_manager_access_catalog_editor_and_photo(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk()->assertSee('Manager sign in');
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->actingAs($user)->post('/admin/products')->assertForbidden();
        $user->forceFill(['is_manager' => true])->save();
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertSee('Products');
        $this->get('/admin/products/new')->assertOk();
        $this->get('/admin/products/tee')->assertOk()->assertSee('Ivory');
        $productImage = UploadedFile::fake()->createWithContent('test.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $productData = [
            'name' => '<Cap>',
            'description' => 'Lightweight',
            'category' => 'Hats',
            'price' => 25,
            'size_guide' => 'M 55 cm',
            'image' => $productImage,
            'variants' => [['color' => 'Blue', 'size' => 'M', 'stock' => 1]],
        ];
        $this->post('/admin/products', $productData)->assertSessionHasNoErrors()->assertRedirect('/admin');
        $cap = Product::where('name', '<Cap>')->firstOrFail();
        $this->get('/admin')->assertSee('<Cap>')->assertDontSee('<Cap>', false);
        $this->get('/product-images/'.$cap->image_path)->assertOk();
        $this->getJson('/api/v1/products/'.$cap->id)->assertJsonPath('size_guide', 'M 55 cm')->assertJsonPath('variants.0.stock', 1);
    }

    /**
     * يتأكد من إرسال تنبيه واحد عند توفّر اللون والمقاس المطلوبين
     * يتحقق من رفض تحديث المخزون بنسخة قديمة
     */
    public function test_only_requested_variant_triggers_single_alert_when_available(): void
    {
        $buyer = User::factory()->create();
        $admin = User::factory()->create(['is_manager' => true]);
        $watch = Product::findOrFail('watch');
        $goldVariant = $watch->variants->first();
        $this->actingAs($admin);
        $variants = [
            ['size' => 'One size', 'color' => 'Gold', 'stock' => 0],
            ['size' => 'One size', 'color' => 'Black', 'stock' => 1],
        ];
        $productData = $watch->only([
            'name',
            'description',
            'price',
            'category',
            'version',
        ]) + ['variants' => $variants];
        $this->post('/admin/products/watch', $productData)->assertSessionHasNoErrors();
        $this->post('/admin/products/watch', $productData)->assertSessionHasErrors('version');
        $blackVariant = $watch->refresh()->variants->last();
        Sanctum::actingAs($buyer);
        $this->putJson('/api/v1/alerts/'.$blackVariant->id)->assertConflict();
        $this->putJson('/api/v1/alerts/'.$goldVariant->id)->assertNoContent();
        $this->deleteJson('/api/v1/alerts/'.$goldVariant->id)->assertNoContent();
        $this->assertDatabaseCount('stock_alerts', 0);
        $this->putJson('/api/v1/alerts/'.$goldVariant->id)->assertNoContent();
        $this->getJson('/api/v1/shop')->assertJsonPath('alert_ids', [$goldVariant->id]);
        $this->getJson('/api/v1/products?color=Black')->assertJsonPath('0.id', 'watch');
        $cartItem = ['product_id' => 'watch', 'size' => 'One size', 'quantity' => 1];
        $this->postJson('/api/v1/cart/items', $cartItem)->assertConflict();
        $this->postJson('/api/v1/cart/items', $cartItem + ['color' => 'Black'])->assertOk()->assertJsonPath('data.items.0.stock', 1);
        $this->getJson('/api/v1/shop')->assertJsonPath('details.bag.watch/One size/Black', 1);
        $this->actingAs($admin, 'web');
        $productData['version'] = 1;
        $productData['variants'][0]['stock'] = 2;
        $this->post('/admin/products/watch', $productData)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notifications', ['user_id' => $buyer->id, 'product_id' => 'watch']);
        $this->assertDatabaseCount('stock_alerts', 0);
        $this->assertDatabaseCount('notifications', 1);
    }

    /**
     * يتأكد أن تكرار الطلب يضيف المتاح فقط ويحافظ على سعر الطلب الأصلي
     */
    public function test_reorder_merges_current_inventory_and_preserves_historical_price(): void
    {
        $buyer = User::factory()->create();
        Sanctum::actingAs($buyer);
        $this->getJson('/api/v1/shop');
        $shopData = [
            'name' => $buyer->name,
            'email' => $buyer->email,
            'revision' => 0,
            'bag' => ['tee/M' => 2, 'bag/One size' => 1],
            'settings' => ['updates'],
            'saved' => [],
            'addresses' => ["Home\nName\nStreet\nCity"],
        ];
        $this->putJson('/api/v1/shop', $shopData)->assertOk();
        $orderId = $this->postJson('/api/v1/orders', [
            'request_id' => 'first',
            'expected_total' => 134,
            'revision' => 1,
        ])->assertCreated()->json('order.id');
        $this->assertDatabaseHas('product_variants', ['product_id' => 'tee', 'size' => 'M', 'stock' => 8]);
        $this->postJson('/api/v1/orders/'.$orderId.'/cancel')->assertOk();
        $this->assertDatabaseHas('product_variants', ['product_id' => 'tee', 'size' => 'M', 'stock' => 10]);
        Product::whereKey('tee')->update(['price' => 35]);
        DB::table('product_variants')->where('product_id', 'bag')->update(['stock' => 0]);
        $this->postJson('/api/v1/cart/items', [
            'product_id' => 'tee',
            'size' => 'M',
            'quantity' => 9,
        ])->assertOk();
        $reorderUrl = '/api/v1/orders/'.$orderId.'/reorder';
        $this->postJson($reorderUrl, ['revision' => 3])->assertOk()->assertJsonPath('data.added', 1)->assertJsonPath('data.unavailable', 2)->assertJsonPath('data.total', 356);
        $this->postJson($reorderUrl, ['revision' => 3])->assertConflict();
        $this->assertDatabaseHas('order_items', ['unit_price' => 32]);
        Sanctum::actingAs(User::factory()->create());
        $this->postJson($reorderUrl, ['revision' => 0])->assertNotFound();
    }

    /**
     * يتأكد من وصول تحديث الطلب إلى جهاز صاحبه وتوقّف الإرسال بعد حذف رمز الدخول
     */
    public function test_order_transition_delivers_only_to_owners_registered_device(): void
    {
        Http::fake(['api.onesignal.com/*' => Http::response(['id' => 'accepted'])]);
        config(['services.onesignal.id' => 'app', 'services.onesignal.key' => 'secret']);
        $buyer = User::factory()->create();
        $token = $buyer->createToken('mobile');
        $subscriptionId = fake()->uuid();
        $this->withToken($token->plainTextToken)->getJson('/api/v1/shop')->assertJsonPath('push_app_id', 'app')->assertJsonMissing(['secret']);
        $this->withToken($token->plainTextToken)->putJson('/api/v1/push-device', ['subscription_id' => $subscriptionId])->assertNoContent();
        $order = Order::create([
            'user_id' => $buyer->id,
            'address' => 'Home',
            'payment' => 'Cash',
            'subtotal' => 12,
            'total' => 18,
            'discount' => 0,
            'shipping' => 6,
            'request_id' => 'sale',
        ])->refresh();
        $this->actingAs(User::factory()->create(['is_manager' => true]), 'web');
        $statusUrl = '/admin/orders/'.$order->id;
        $this->post($statusUrl, ['status' => 'Delivered'])->assertConflict();
        $this->post($statusUrl, ['status' => 'Shipped'])->assertRedirect('/admin');
        $this->assertDatabaseHas('notifications', ['order_id' => $order->id, 'body' => 'Shipped']);
        Http::assertSent(fn ($request) => $request['include_subscription_ids'] === [$subscriptionId] && $request['contents']['en'] === 'Shipped');
        $token->accessToken->delete();
        $this->assertDatabaseCount('push_devices', 0);
        $this->post($statusUrl, ['status' => 'Delivered'])->assertRedirect('/admin');
        Http::assertSentCount(1);
    }
}
