<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SendStorePush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public string $deliveryId;

    /**
     * يحدّد الإشعار المطلوب ويولّد معرّفًا ثابتًا تستخدمه كل محاولات إرساله
     */
    public function __construct(public int $notificationId)
    {
        $this->deliveryId = (string) Str::uuid();
    }

    /**
     * يرسل الإشعار إلى أجهزة المستخدم عبر خدمة ون سيغنال
     * إذا حُذف الإشعار أو لم توجد أجهزة، تنتهي المهمة دون إرسال
     */
    public function handle(): void
    {
        $notification = DB::table('notifications')->find($this->notificationId);
        if (! $notification) {
            return;
        }
        $subscriptionIds = DB::table('push_devices')->where('user_id', $notification->user_id)->pluck('subscription_id');
        if ($subscriptionIds->isEmpty()) {
            return;
        }
        $response = Http::withToken(config('services.onesignal.key'), 'Key')
            ->timeout(10)
            ->post('https://api.onesignal.com/notifications?c=push', [
                'app_id' => config('services.onesignal.id'),
                'include_subscription_ids' => $subscriptionIds->all(),
                'headings' => ['en' => $notification->title],
                'contents' => ['en' => $notification->body],
                'data' => ['order_id' => $notification->order_id, 'product_id' => $notification->product_id],
                'idempotency_key' => $this->deliveryId,
            ])->throw();
        if (! $response->json('id')) {
            throw new \RuntimeException('Push delivery was not accepted.');
        }
    }
}
