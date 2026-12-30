<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class DeliveryLocationController extends Controller
{
    /**
     * يعطي الأولوية للأردن عند البحث عن عنوان
     * يميّز مدينة عمّان عن سلطنة عُمان عند البحث بالعربية
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate(['text' => 'required|string|min:2|max:150']);

        $text = trim($validated['text']);
        $searchParameters = ['text' => $text, 'limit' => 5, 'bias' => 'countrycode:jo'];

        if (preg_match('/\p{Arabic}/u', $text)) {
            $searchParameters['lang'] = 'ar';

            if (preg_match('/^\x{0639}\x{0645}[\x{064E}\x{0651}]*\x{0627}\x{0646}$/u', $text)) {
                $searchParameters['text'] = 'Amman, Jordan';
            }
        }

        return $this->lookup('search', $searchParameters);
    }

    /**
     * يتأكد من نطاق خطّي العرض والطول ثم يطلب العنوان الأقرب للنقطة المختارة
     */
    public function reverse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lon' => 'required|numeric|between:-180,180',
        ]);

        return $this->lookup('reverse', $validated + ['limit' => 1]);
    }

    /**
     * يطلب بيانات العنوان من خدمة الخرائط ويستبعد الإحداثيات غير الصالحة
     * يوحّد أسماء حقول العنوان ليفهمها التطبيق في البحث بالنص أو بالموقع
     */
    private function lookup(string $operation, array $searchParameters): JsonResponse
    {
        $apiKey = config('services.geoapify.key');
        abort_unless(is_string($apiKey) && $apiKey !== '', 503, 'Address search is not configured yet.');

        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(8)
                ->get('https://api.geoapify.com/v1/geocode/'.$operation, $searchParameters + [
                    'format' => 'json',
                    'apiKey' => $apiKey,
                ]);
        } catch (ConnectionException) {
            abort(502, 'Address lookup is temporarily unavailable.');
        }

        abort_unless($response->successful(), 502, 'Address lookup is temporarily unavailable.');

        return response()->json(collect($response->json('results', []))
            ->filter(fn ($place) => is_array($place) && is_numeric($place['lat'] ?? null) && is_numeric($place['lon'] ?? null))
            ->map(fn (array $place) => [
                'lat' => (float) $place['lat'],
                'lon' => (float) $place['lon'],
                'label' => $place['name'] ?? $place['address_line1'] ?? '',
                'street' => trim(implode(' ', array_filter([
                    $place['street'] ?? null,
                    $place['housenumber'] ?? null,
                ]))),
                'district' => $place['suburb'] ?? $place['district'] ?? '',
                'city' => $place['city'] ?? $place['town'] ?? $place['village'] ?? $place['municipality'] ?? '',
                'postcode' => $place['postcode'] ?? '',
                'country' => $place['country'] ?? '',
                'display' => $place['formatted'] ?? '',
            ])->values());
    }
}
