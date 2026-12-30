<?php

namespace App\Http\Controllers;

use App\Mail\CodeSender;
use App\Models\Order;
use App\Models\User;
use Google\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AccountController extends Controller
{
    /**
     * ينشئ رمز دخول صالحًا ليوم واحد ويعيده للتطبيق ليرسله مع طلبات الحساب
     */
    private function session(User $user): JsonResponse
    {
        return response()->json(['token' => $user->createToken('lumo', ['*'], now()->addDay())->plainTextToken]);
    }

    /**
     * يتحقق من بيانات التسجيل، ويرسل رمزًا للبريد ويحفظ الطلب مؤقتًا
     * يعيد معرّف المحاولة للتطبيق ويؤجّل إنشاء الحساب حتى ينجح التحقق
     */
    public function register(Request $request): JsonResponse
    {
        $request->merge(['email' => strtolower($request->string('email'))]);
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:254|unique:users,email',
            'password' => 'required|string|min:8|max:72',
        ]);

        DB::table('registration_codes')->where('expires_at', '<=', now()->subMinutes(20))->delete();
        $challenge = (string) Str::uuid();
        $codeDigest = CodeSender::issue($validated['email'], true);
        DB::table('registration_codes')->upsert([[
            'email' => $validated['email'],
            'challenge' => $challenge,
            'name' => $validated['name'],
            'password_hash' => Hash::make($validated['password']),
            'digest' => $codeDigest,
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
        ]], ['email']);

        return response()->json(['challenge' => $challenge], 202);
    }

    /**
     * يرسل رمزًا جديدًا إذا كان التجديد متاحًا ويصفّر عدّاد المحاولات
     */
    public function resendRegistration(Request $request): JsonResponse
    {
        $validated = $request->validate(['challenge' => 'required|uuid']);
        $registrationQuery = DB::table('registration_codes')->where('challenge', $validated['challenge']);
        $pendingRegistration = $registrationQuery->first();
        abort_unless(
            $pendingRegistration && now()->subMinutes(20)->lt($pendingRegistration->expires_at),
            422,
            'Please restart registration.'
        );

        $codeDigest = CodeSender::issue($pendingRegistration->email, true);
        $updatedCount = $registrationQuery->where('digest', $pendingRegistration->digest)->update([
            'digest' => $codeDigest,
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
        ]);
        abort_unless($updatedCount, 422, 'Please restart registration.');

        return response()->json(['message' => 'Check your email for the new code.']);
    }

    /**
     * يتحقق من صلاحية الرمز وعدد المحاولات ثم ينشئ الحساب ويؤكّد البريد
     * يحذف طلب التسجيل المؤقت ويعيد رمز الدخول عند النجاح
     */
    public function verifyRegistration(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge' => 'required|uuid',
            'code' => 'required|digits:6',
        ]);
        $registrationResponse = DB::transaction(function () use ($validated) {
            $registrationQuery = DB::table('registration_codes')
                ->where('challenge', $validated['challenge'])
                ->where('expires_at', '>', now())
                ->where('attempts', '<', 5);
            $pendingRegistration = $registrationQuery->lockForUpdate()->first();

            if (! $pendingRegistration) {
                return null;
            }
            if (! hash_equals($pendingRegistration->digest, CodeSender::digest($validated['code']))) {
                $registrationQuery->increment('attempts');

                return null;
            }

            abort_if(User::where('email', $pendingRegistration->email)->exists(), 422, 'This email is already registered.');
            $user = User::create([
                'email' => $pendingRegistration->email,
                'name' => $pendingRegistration->name,
                'password' => $pendingRegistration->password_hash,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $registrationQuery->delete();

            return $this->session($user)->setStatusCode(201);
        }, 3);
        abort_unless($registrationResponse, 422, 'Incorrect or expired code.');

        return $registrationResponse;
    }

    /**
     * يبحث عن الحساب بالبريد ويتحقق من كلمة المرور قبل إصدار رمز الدخول
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email|max:254',
            'password' => 'required|string|max:72',
        ]);
        $user = User::where('email', strtolower($request->email))->first();
        abort_unless($user && Hash::check($request->password, $user->password), 401, 'Invalid credentials.');

        return $this->session($user);
    }

    /**
     * يتحقق من هوية المستخدم وبريده المؤكّد لدى جوجل
     * يفتح الحساب المرتبط أو يربط حسابًا موجودًا أو ينشئ حسابًا جديدًا
     * تحتاج حسابات الإدارة إلى تسجيل الدخول بكلمة المرور
     */
    public function google(Request $request): JsonResponse
    {
        $validated = $request->validate(['id_token' => 'required|string|max:4096']);
        $clientId = config('services.google.client_id');
        abort_unless(is_string($clientId) && $clientId !== '', 503, 'Google sign-in is not configured.');

        try {
            $googleClaims = (new Client(['client_id' => $clientId]))->verifyIdToken($validated['id_token']);
        } catch (GuzzleException) {
            abort(503, 'Google sign-in is temporarily unavailable.');
        } catch (\UnexpectedValueException|\DomainException|\InvalidArgumentException) {
            abort(401, 'Invalid Google sign-in.');
        }

        $email = strtolower($googleClaims['email'] ?? '');
        abort_unless(
            ($googleClaims['email_verified'] ?? false) === true
            && filter_var($email, FILTER_VALIDATE_EMAIL)
            && str_ends_with($email, '@gmail.com')
            && is_string($googleClaims['sub'] ?? null),
            401,
            'Sign in with a verified Gmail account.'
        );

        $user = User::where('google_subject', $googleClaims['sub'])->first();
        abort_if($user?->is_manager, 403, 'Use your password to sign in to an administrator account.');
        if ($user) {
            return $this->session($user);
        }

        $user = DB::transaction(function () use ($email, $googleClaims) {
            $linkedAccount = User::where('email', $email)->lockForUpdate()->first();
            if ($linkedAccount) {
                abort_if(
                    $linkedAccount->is_manager || ! $linkedAccount->email_verified_at || $linkedAccount->google_subject,
                    409,
                    'Use your existing LUMO sign-in.'
                );
            } else {
                $linkedAccount = new User([
                    'name' => Str::limit($googleClaims['name'] ?? Str::before($email, '@'), 100, ''),
                    'email' => $email,
                    'password' => Str::random(48),
                ]);
                $linkedAccount->email_verified_at = now();
            }
            $linkedAccount->google_subject = $googleClaims['sub'];
            $linkedAccount->save();

            return $linkedAccount;
        });

        return $this->session($user);
    }

    /**
     * يلغي رمز الدخول المستخدم في الطلب الحالي ويترك الجلسات الأخرى مفتوحة
     */
    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /**
     * يفحص كلمة المرور الحالية قبل تحديثها
     * يلغي رموز الاستعادة وجلسات الأجهزة الأخرى
     */
    public function password(Request $request): Response
    {
        $request->validate([
            'current' => 'required|string',
            'password' => 'required|string|min:8|max:72',
        ]);
        $user = $request->user();
        abort_unless(Hash::check($request->current, $user->password), 422, 'Incorrect current password.');
        DB::table('recovery_codes')->where('user_id', $user->id)->delete();
        $user->update(['password' => $request->password]);
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return response()->noContent();
    }

    /**
     * يتحقق من كلمة المرور وعدم وجود طلبات نشطة قبل حذف الحساب ورموز الدخول
     */
    public function destroy(Request $request): Response
    {
        $request->validate(['password' => 'required|string']);
        $user = $request->user();
        abort_unless(Hash::check($request->password, $user->password), 422, 'Incorrect password.');

        $hasActiveOrders = Order::where('user_id', $user->id)
            ->whereIn('status', ['Processing', 'Shipped'])
            ->exists();
        abort_if($hasActiveOrders, 409, 'Resolve active orders first.');

        $user->tokens()->delete();
        $user->delete();

        return response()->noContent();
    }
}
