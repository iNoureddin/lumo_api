<?php

namespace Tests\Feature;

use App\Mail\VerificationCode;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    /**
     * يتأكد من أن الزائر يستطيع تصفح المنتجات
     * يتحقق من ضرورة تأكيد البريد قبل إتاحة بيانات الحساب
     */
    public function test_login_and_private_shop(): void
    {
        $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(6);
        $this->getJson('/api/v1/shop')->assertUnauthorized();
        $credentials = ['email' => 'buyer@example.com', 'password' => 'samplepassword'];
        Mail::fake();
        $challenge = $this->postJson('/api/v1/register', $credentials + ['name' => 'Buyer'])->assertStatus(202)->assertJsonMissingPath('token')->json('challenge');
        $this->assertDatabaseMissing('users', ['email' => $credentials['email']]);
        $code = Mail::sent(VerificationCode::class)->sole()->code;
        $this->postJson('/api/v1/register/verify', compact('challenge', 'code'))->assertCreated()->assertJsonStructure(['token']);
        $this->assertNotNull(User::where('email', $credentials['email'])->firstOrFail()->email_verified_at);
        $this->postJson('/api/v1/register/verify', compact('challenge', 'code'))->assertUnprocessable();
        $this->postJson('/api/v1/login', ['password' => 'wrongpass'] + $credentials)->assertUnauthorized();
        $token = $this->postJson('/api/v1/login', $credentials)->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/v1/shop')->assertOk()->assertJsonPath('revision', 0);
        $this->postJson('/api/v1/logout')->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    /**
     * يتأكد من رجوع المخزون عند اختلاف السعر ومن عدم تكرار الطلب
     * يتحقق من أن تكرار الإلغاء لا يعيد الكمية مرتين
     */
    public function test_checkout_rollback_idempotency_ownership_and_cancel(): void
    {
        $buyer = User::factory()->create();
        Sanctum::actingAs($buyer);
        $this->getJson('/api/v1/shop')->assertOk();
        $shopData = [
            'name' => $buyer->name,
            'email' => $buyer->email,
            'bag' => ['blazer/M' => 1, 'shoe/8' => 1],
            'settings' => ['coupon'],
            'saved' => ['tee'],
            'addresses' => ["Home\nTest\nStreet\nCity"],
            'revision' => 0,
        ];
        $this->putJson('/api/v1/shop', ['bag' => ['shoe/XS' => 1]] + $shopData)->assertUnprocessable();
        $this->putJson('/api/v1/shop', $shopData)->assertOk();
        $this->putJson('/api/v1/shop', $shopData)->assertConflict();
        $checkoutData = ['revision' => 1, 'request_id' => 'test1', 'expected_total' => 159];
        $this->postJson('/api/v1/orders', ['expected_total' => 1] + $checkoutData)->assertConflict();
        $this->assertEquals(50, Product::find('blazer')->stock);
        $orderId = $this->postJson('/api/v1/orders', $checkoutData)->assertCreated()->assertJsonPath('order.total', 159)->json('order.id');
        $this->postJson('/api/v1/orders', $checkoutData)->assertOk()->assertJsonPath('order.id', $orderId);
        $this->assertDatabaseCount('orders', 1);
        $this->assertEquals(49, Product::find('blazer')->stock);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/orders')->assertJsonCount(0);
        $this->postJson("/api/v1/orders/$orderId/cancel")->assertNotFound();
        Sanctum::actingAs($buyer);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->postJson("/api/v1/orders/$orderId/cancel")->assertOk();
        }
        $this->assertEquals(50, Product::find('blazer')->stock);
    }
}
