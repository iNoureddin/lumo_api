<?php

namespace App\Http\Controllers;

use App\Mail\CodeSender;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecoveryController extends Controller
{
    /**
     * يتحقق من صيغة البريد ثم يبحث عن الحساب المرتبط به
     * يعيد قيمة خالية إذا لم يجد الحساب
     */
    private function user(Request $request): ?User
    {
        $request->validate(['email' => 'required|email|max:254']);

        return User::where('email', strtolower($request->email))->first();
    }

    /**
     * يرسل رمز استعادة إذا وجد الحساب
     * يعيد الرسالة نفسها في الحالتين حتى لا يكشف إن كان البريد مسجّلًا
     */
    public function forgot(Request $request): JsonResponse
    {
        $user = $this->user($request);
        CodeSender::ensureConfigured();
        if ($user) {
            $codeDigest = CodeSender::issue($user->email, false);
            DB::table('recovery_codes')->updateOrInsert(['user_id' => $user->id], [
                'digest' => $codeDigest,
                'attempts' => 0,
                'ticket' => null,
                'expires_at' => now()->addMinutes(10),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return response()->json(['message' => 'If the account exists a code was sent.']);
    }

    /**
     * يفحص رمز البريد وعدد المحاولات
     * يصدر رمزًا لتغيير كلمة المرور تنتهي صلاحيته بعد خمس دقائق
     *
     * @return array{token: string}
     */
    public function verify(Request $request): array
    {
        $user = $this->user($request);
        $request->validate(['code' => 'required|digits:6']);
        $resetToken = DB::transaction(function () use ($user, $request) {
            if (! $user) {
                return null;
            }

            $recoveryQuery = DB::table('recovery_codes')
                ->where('user_id', $user->id)
                ->whereNull('ticket')
                ->where('expires_at', '>', now())
                ->where('attempts', '<', 5);
            $recoveryCode = $recoveryQuery->lockForUpdate()->first();
            if (! $recoveryCode) {
                return null;
            }
            if (! hash_equals($recoveryCode->digest, CodeSender::digest((string) $request->code))) {
                $recoveryQuery->increment('attempts');

                return null;
            }
            $newToken = Str::random(64);
            $recoveryQuery->update([
                'ticket' => CodeSender::digest($newToken),
                'expires_at' => now()->addMinutes(5),
            ]);

            return $newToken;
        });
        abort_unless($resetToken, 422, 'Incorrect or expired code.');

        return ['token' => $resetToken];
    }

    /**
     * يستخدم رمز الاستعادة مرة واحدة لتحديث كلمة المرور وإلغاء رموز الدخول
     */
    public function reset(Request $request): Response
    {
        $user = $this->user($request);
        $request->validate([
            'token' => 'required|string|size:64',
            'password' => 'required|string|min:8|max:72|confirmed',
        ]);
        DB::transaction(function () use ($user, $request) {
            $tokenConsumed = $user && DB::table('recovery_codes')
                ->where(['user_id' => $user->id, 'ticket' => CodeSender::digest($request->token)])
                ->where('expires_at', '>', now())
                ->delete();
            abort_unless($tokenConsumed, 422, 'Invalid or expired reset request.');

            $user->update(['password' => $request->password]);
            $user->tokens()->delete();
        });

        return response()->noContent();
    }
}
