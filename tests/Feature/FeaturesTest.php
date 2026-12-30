<?php

namespace Tests\Feature;

use App\Mail\VerificationCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    const V = '/api/v1/';

    /**
     * يتحقق من نتائج البحث والتصفية وترتيب المنتجات وتقسيمها إلى صفحات
     */
    public function test_catalog_filters_and_pages(): void
    {
        $this->getJson(self::V.'categories')->assertOk()->assertJsonCount(5);
        $this->getJson(self::V.'banners')->assertOk()->assertJsonCount(3);
        $this->getJson(self::V.'categories/Clothes/products?size=M&sort=price_asc&page=1&per_page=1')->assertOk()->assertJsonPath('total', 2)->assertJsonPath('data.0.id', 'tee');
        $this->getJson(self::V.'products?q=blazer&color=Sand&min=80&max=90&rating=4')->assertJsonCount(1);
    }

    /**
     * يتأكد من رفض طلب المفضلة للزائر حتى عند فتح الرابط من المتصفح
     * يتحقق من أن رسالة الخطأ تصل بصيغة جيسون
     */
    public function test_favorites_returns_401_json_when_opened_in_a_browser_without_a_token(): void
    {
        $response = $this->get(self::V.'favorites', ['Accept' => 'text/html']);

        $response->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    }

    /**
     * يتابع رحلة المشتري من تحديث حسابه وسلته حتى استخدام الكوبون وإلغاء الطلب
     * يتأكد أيضًا من منع مستخدم آخر من حذف العنوان أو عنصر السلة
     */
    public function test_account_and_basket(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->putJson(self::V.'profile', ['name' => 'Lumo Tester'])->assertOk();
        $this->getJson(self::V.'profile')->assertJsonPath('name', 'Lumo Tester');
        $this->postJson(self::V.'profile/avatar', ['avatar' => 'bad'])->assertUnprocessable();
        $this->postJson(self::V.'favorites', ['product_id' => 'tee'])->assertOk();
        $this->getJson(self::V.'favorites')->assertExactJson(['tee']);
        $this->deleteJson(self::V.'favorites/tee')->assertOk();
        $addressId = $this->postJson(self::V.'addresses', ['address' => "Home\nName\nStreet\nCity"])->assertOk()->json('data.0.id');
        $this->putJson(self::V."addresses/$addressId", ['address' => "Office\nName\nStreet\nCity"])->assertOk();
        $this->patchJson(self::V."addresses/$addressId/default")->assertOk();
        $cartItemId = $this->postJson(self::V.'cart/items', [
            'product_id' => 'tee',
            'size' => 'M',
            'quantity' => 1,
        ])->assertOk()->json('data.items.0.id');
        $this->patchJson(self::V."cart/items/$cartItemId", ['quantity' => 2])->assertJsonPath('data.total', 70);
        $this->postJson(self::V.'coupons/validate', ['code' => 'bad'])->assertUnprocessable();
        $revision = $this->postJson(self::V.'cart/coupon', ['code' => 'LUMO8'])->assertJsonPath('data.total', 62)->json('revision');
        $this->getJson(self::V.'shop')->assertJsonPath('details.bag.tee/M', 2);
        Sanctum::actingAs(User::factory()->create());
        $this->deleteJson(self::V."addresses/$addressId")->assertNotFound();
        $this->deleteJson(self::V."cart/items/$cartItemId")->assertNotFound();
        Sanctum::actingAs($user);
        $orderId = $this->postJson(self::V.'orders', [
            'expected_total' => 62,
            'revision' => $revision,
            'request_id' => 'checkout',
        ])->assertCreated()->json('order.id');
        $this->getJson(self::V.'cart')->assertJsonPath('total', 0);
        $this->getJson(self::V."orders/$orderId/tracking")->assertJsonPath('status', 'Processing');
        $paymentId = $this->postJson(self::V.'payments', ['order_id' => $orderId])->assertOk()->json('id');
        $this->postJson(self::V."payments/$paymentId/verify")->assertJsonPath('paid', false);
        $notificationId = $this->getJson(self::V.'notifications')->assertJsonCount(1)->json('0.id');
        $this->patchJson(self::V."notifications/$notificationId/read")->assertNoContent();
        $this->deleteJson(self::V."notifications/$notificationId")->assertNoContent();
        $this->postJson(self::V."orders/$orderId/cancel")->assertOk();
        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'status' => 'cancelled']);
    }

    /**
     * يتأكد أن صاحب المراجعة وحده يستطيع حذفها وأن التطبيق يميّز مراجعته
     */
    public function test_review_ownership(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $reviewData = ['body' => 'Nice fit', 'stars' => 5];
        $this->postJson(self::V.'products/tee/reviews', $reviewData)->assertCreated();
        $reviewId = $this->getJson(self::V.'products/tee/reviews')->assertJsonPath('0.mine', true)->json('0.id');
        Sanctum::actingAs(User::factory()->create());
        $this->deleteJson(self::V."reviews/$reviewId")->assertNotFound();
        Sanctum::actingAs($user);
        $this->putJson(self::V."reviews/$reviewId", $reviewData)->assertNoContent();
        $this->deleteJson(self::V."reviews/$reviewId")->assertNoContent();
    }

    /**
     * يتحقق من تغيير كلمة المرور مرة واحدة فقط باستخدام رمز الاستعادة الصالح
     */
    public function test_recovery_is_single_use(): void
    {
        $user = User::factory()->create();
        $emailPayload = ['email' => $user->email];
        Mail::fake();
        $this->postJson(self::V.'forgot-password', $emailPayload)->assertOk();
        $code = Mail::sent(VerificationCode::class)->last()->code;
        $this->postJson(self::V.'verify-otp', $emailPayload + ['code' => '000000'])->assertUnprocessable();
        $resetToken = $this->postJson(self::V.'verify-otp', $emailPayload + ['code' => $code])->assertOk()->json('token');
        $data = $emailPayload + [
            'token' => $resetToken,
            'password' => 'newpassword',
            'password_confirmation' => 'newpassword',
        ];
        $this->postJson(self::V.'reset-password', $data)->assertNoContent();
        $this->assertTrue(Hash::check('newpassword', $user->refresh()->password));
        $this->postJson(self::V.'reset-password', $data)->assertUnprocessable();
    }

    /**
     * يتحقق من نقل السلة والمفضلة والعناوين مع الحفاظ على رقم النسخة
     */
    public function test_existing_basket_survives_the_schema_transition(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $migration = require database_path('migrations/2026_12_18_000001_expand_store.php');
        $migration->down();
        $user = User::factory()->create();
        $previousDetails = [
            'saved' => ['bag'],
            'bag' => ['tee/M' => 2],
            'addresses' => ["Home\nName\nStreet\nCity"],
            'settings' => ['dark'],
        ];
        DB::table('shopping_states')->insert([
            'user_id' => $user->id,
            'details' => json_encode($previousDetails),
            'revision' => 7,
        ]);
        $migration->up();
        Sanctum::actingAs($user);
        $this->getJson(self::V.'shop')->assertOk()->assertJsonPath('revision', 7)->assertJsonPath('details.saved', ['bag'])->assertJsonPath('details.addresses', $previousDetails['addresses'])->assertJsonPath('details.bag.tee/M', 2);
        $this->assertDatabaseHas('cart_items', ['product_id' => 'tee', 'size' => 'M', 'quantity' => 2]);
        $this->assertDatabaseHas('favorites', ['product_id' => 'bag', 'user_id' => $user->id]);
    }

    /**
     * يتأكد من رفض الرمز الصحيح بعد خمس محاولات خاطئة أو بعد انتهاء صلاحيته
     */
    public function test_recovery_attempt_limit_and_expiration(): void
    {
        $user = User::factory()->create();
        $emailPayload = ['email' => $user->email];
        Mail::fake();
        $this->postJson(self::V.'forgot-password', $emailPayload)->assertOk();
        $code = Mail::sent(VerificationCode::class)->last()->code;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(self::V.'verify-otp', $emailPayload + ['code' => '000000'])->assertUnprocessable();
        }
        $this->postJson(self::V.'verify-otp', $emailPayload + ['code' => $code])->assertUnprocessable();
        $this->postJson(self::V.'forgot-password', $emailPayload)->assertOk();
        $code = Mail::sent(VerificationCode::class)->last()->code;
        $this->travel(11)->minutes();
        $this->postJson(self::V.'verify-otp', $emailPayload + ['code' => $code])->assertUnprocessable();
    }

    /**
     * يتحقق من إزالة الخصم عند تفريغ السلة ورفض إضافة منتج نفد من المخزون
     */
    public function test_clearing_cart_and_coupon(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $cartItem = ['product_id' => 'tee', 'quantity' => 1, 'size' => 'M'];
        $cartItemId = $this->postJson(self::V.'cart/items', $cartItem)->assertOk()->json('data.items.0.id');
        $this->postJson(self::V.'cart/coupon', ['code' => 'LUMO8'])->assertJsonPath('data.discount', 8);
        $this->deleteJson(self::V.'cart/coupon')->assertJsonPath('data.discount', 0);
        $this->deleteJson(self::V."cart/items/$cartItemId")->assertJsonPath('data.total', 0);
        $this->postJson(self::V.'cart/items', $cartItem)->assertOk();
        $this->deleteJson(self::V.'cart')->assertJsonPath('data.total', 0);
        $this->postJson(self::V.'cart/items', [
            'product_id' => 'watch',
            'size' => 'One size',
            'quantity' => 1,
        ])->assertConflict();
    }
}
