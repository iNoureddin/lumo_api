<?php

namespace App\Mail;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class CodeSender
{
    /**
     * يوقف إرسال الرموز إذا كانت بيانات الدخول إلى بريد جيميل ناقصة
     */
    public static function ensureConfigured(): void
    {
        $usesGmail = config('mail.default') === 'smtp' && config('mail.mailers.smtp.host') === 'smtp.gmail.com';
        if ($usesGmail && (! config('mail.mailers.smtp.username') || ! config('mail.mailers.smtp.password'))) {
            abort(503, 'Email delivery is not configured yet. Please try again later.');
        }
    }

    /**
     * يحسب بصمة الرمز بمفتاح التطبيق لحفظها ومقارنتها عند التحقق
     */
    public static function digest(string $value): string
    {
        return hash_hmac('sha256', $value, config('app.key'));
    }

    /**
     * يحدّ عدد مرات الإرسال، ثم يرسل رمزًا من ست خانات ويعيد بصمته لحفظها
     */
    public static function issue(string $email, bool $isRegistration): string
    {
        self::ensureConfigured();
        $rateLimitKey = 'mail-code:'.hash('sha256', $email).($isRegistration ? ':register' : ':recover');
        abort_if(RateLimiter::tooManyAttempts($rateLimitKey, 3), 429, 'Please wait a minute before requesting another code.');
        RateLimiter::hit($rateLimitKey, 60);
        $code = (string) random_int(100000, 999999);
        try {
            $sentMessage = Mail::to($email)->send(new VerificationCode($code, $isRegistration));
        } catch (TransportExceptionInterface) {
            abort(503, 'Could not send the email. Please try again later.');
        }
        if (! $sentMessage && ! app()->runningUnitTests()) {
            abort(503, 'Could not send the email. Please try again later.');
        }

        return self::digest($code);
    }
}
