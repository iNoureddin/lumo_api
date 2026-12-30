<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class VerificationCode extends Mailable
{
    /**
     * يحفظ رمز التحقق ونوع العملية لتستخدمهما رسالة البريد
     */
    public function __construct(public string $code, public bool $registration) {}

    /**
     * يختار عنوان الرسالة حسب الغرض من الرمز للتسجيل أو لاستعادة الحساب
     */
    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->registration ? 'Verify your LUMO email' : 'Reset your LUMO password');
    }

    /**
     * يحدد قالب البريد الذي يعرض رمز التحقق للمستخدم
     */
    public function content(): Content
    {
        return new Content(view: 'mail.verification-code');
    }
}
