<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'avatar', 'is_manager', 'is_delivery', 'google_subject'])]
class User extends Authenticatable
{
    /**
     * يسجّل إجراءً يحذف رموز استعادة الحساب عند تغيير البريد أو كلمة المرور
     */
    protected static function booted(): void
    {
        static::updated(function (User $user) {
            if ($user->wasChanged(['email', 'password'])) {
                DB::table('recovery_codes')->where('user_id', $user->id)->delete();
            }
        });
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, \Laravel\Sanctum\HasApiTokens, Notifiable;

    /**
     * يحوّل وقت تأكيد البريد إلى تاريخ، ويخزّن كلمة المرور على شكل بصمة
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
