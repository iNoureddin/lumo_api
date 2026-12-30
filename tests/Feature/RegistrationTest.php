<?php

namespace Tests\Feature;

use App\Mail\VerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * يتحقق من منع الدخول قبل التأكيد وإمكانية تجديد الرمز المنتهي
     */
    public function test_resend_after_expiration_and_no_access_without_verification(): void
    {
        Mail::fake();
        $email = 'buyer@example.com';
        $registrationData = ['email' => $email, 'password' => 'examplepassword', 'name' => 'Customer'];
        $challenge = $this->postJson('/api/v1/register', $registrationData)->assertAccepted()->json('challenge');
        $message = Mail::sent(VerificationCode::class)->sole();
        $this->assertTrue($message->hasTo($email));
        $message->assertSeeInHtml('Verify your email');
        $message->assertSeeInHtml($message->code);
        $this->postJson('/api/v1/login', $registrationData)->assertUnauthorized();
        $this->postJson('/api/v1/verify-otp', ['email' => $email, 'code' => $message->code])->assertUnprocessable();
        $this->travel(11)->minutes();
        $this->postJson('/api/v1/register/verify', ['challenge' => $challenge, 'code' => $message->code])->assertUnprocessable();
        $this->postJson('/api/v1/register/resend', compact('challenge'))->assertOk();
        $code = Mail::sent(VerificationCode::class)->last()->code;
        $this->postJson('/api/v1/register/verify', compact('challenge', 'code'))->assertCreated();
        $this->assertDatabaseCount('registration_codes', 0);
    }

    /**
     * يتأكد من تعطيل الرمز بعد خمس محاولات خاطئة
     * يتحقق من رفض الرمز السابق بعد بدء تسجيل جديد
     */
    public function test_invalid_attempt_limit_and_resubmission(): void
    {
        Mail::fake();
        $registrationData = ['email' => 'test@example.com', 'password' => 'newpassword', 'name' => 'Test'];
        $challenge = $this->postJson('/api/v1/register', $registrationData)->assertAccepted()->json('challenge');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/register/verify', ['challenge' => $challenge, 'code' => '000000'])->assertUnprocessable();
        }
        $code = Mail::sent(VerificationCode::class)->first()->code;
        $this->postJson('/api/v1/register/verify', compact('challenge', 'code'))->assertUnprocessable();
        $this->assertDatabaseCount('users', 0);
        $this->postJson('/api/v1/register', $registrationData)->assertAccepted();
        $this->postJson('/api/v1/register/verify', compact('challenge', 'code'))->assertUnprocessable();
    }

    /**
     * يقرأ الرمز من رسالة الاختبار ويجرّبه في التسجيل واستعادة الحساب
     */
    public function test_rendered_email_reaches_the_transport_and_contains_a_working_code(): void
    {
        config(['mail.default' => 'array']);
        $registrationData = ['email' => 'customer@example.com', 'name' => 'Customer', 'password' => 'password1'];
        $challenge = $this->postJson('/api/v1/register', $registrationData)->assertAccepted()->json('challenge');
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('customer@example.com', $message->getTo()[0]->getAddress());
        $this->assertSame('Verify your LUMO email', $message->getSubject());
        $this->assertSame(1, preg_match('/>([0-9]{6})</', $message->getHtmlBody(), $matches));
        $this->postJson('/api/v1/register/verify', ['challenge' => $challenge, 'code' => $matches[1]])->assertCreated();
        $this->postJson('/api/v1/forgot-password', ['email' => $registrationData['email']])->assertOk();
        $resetEmail = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame('Reset your LUMO password', $resetEmail->getSubject());
        $this->assertSame(1, preg_match('/>([0-9]{6})</', $resetEmail->getHtmlBody(), $matches));
        $this->postJson('/api/v1/verify-otp', [
            'email' => $registrationData['email'],
            'code' => $matches[1],
        ])->assertOk()->assertJsonStructure(['token']);
    }

    /**
     * يتأكد من الإبلاغ عن فشل الإرسال دون كشف بيانات البريد أو حفظ تسجيل ناقص
     */
    public function test_transport_failure_is_reported_without_exposing_smtp_details(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new TransportException('private SMTP details'));
        $this->postJson('/api/v1/register', [
            'email' => 'test@example.com',
            'password' => 'newpassword',
            'name' => 'Test',
        ])->assertStatus(503)->assertDontSee('private SMTP details');
        $this->assertDatabaseCount('registration_codes', 0);
    }

    /**
     * يتأكد من رفض إرسال رموز التسجيل والاستعادة عند نقص إعدادات جيميل
     */
    public function test_unconfigured_gmail_does_not_claim_it_sent_a_code(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.gmail.com',
            'mail.mailers.smtp.password' => null,
        ]);
        $this->postJson('/api/v1/register', [
            'email' => 'test@example.com',
            'password' => 'newpassword',
            'name' => 'Test',
        ])->assertStatus(503);
        $this->assertDatabaseCount('registration_codes', 0);
        $this->postJson('/api/v1/forgot-password', ['email' => 'test@example.com'])->assertStatus(503);
    }
}
