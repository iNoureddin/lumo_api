<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeliveryLocationTest extends TestCase
{
    /**
     * يفحص بيانات العنوان عند البحث بالنص أو بالإحداثيات
     */
    public function test_search_and_reverse_return_delivery_fields(): void
    {
        config(['services.geoapify.key' => 'fake-test-key']);
        Http::preventStrayRequests();
        Http::fake(['api.geoapify.com/v1/geocode/*' => Http::response([
            'results' => [[
                'lat' => 31.95, 'lon' => 35.91, 'name' => 'Example Building',
                'street' => 'Example Street', 'housenumber' => '4',
                'city' => 'Amman', 'postcode' => '11118', 'country' => 'Jordan',
            ]],
        ])]);

        $this->actingAs(new User, 'sanctum');
        $this->getJson('/api/v1/delivery-location/search?text=Amman')
            ->assertOk()->assertJsonPath('0.street', 'Example Street 4');
        $this->getJson('/api/v1/delivery-location/reverse?lat=31.95&lon=35.91')
            ->assertOk()->assertJsonPath('0.postcode', '11118');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/reverse')
            && $request['lat'] === '31.95' && $request['lon'] === '35.91');
    }

    /**
     * يتأكد من رفض الإحداثيات غير الصالحة قبل الاتصال بخدمة البحث عن العناوين
     */
    public function test_reverse_rejects_invalid_coordinates_before_using_provider(): void
    {
        Http::fake();
        $this->actingAs(new User, 'sanctum');
        $this->getJson('/api/v1/delivery-location/reverse?lat=100&lon=35.91')
            ->assertUnprocessable()->assertJsonValidationErrors('lat');
        Http::assertNothingSent();
    }
}
