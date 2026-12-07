<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\ResetAccountPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

class PasswordRecoveryService
{
    public function sendLink(string $email): void
    {
        // Serializes link reissuance with password changes and account status updates.
        DB::transaction(function () use ($email) {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            if (! $user || $user->status === UserStatus::DISABLED) {
                return;
            }
            Password::broker('users')->sendResetLink(['email' => $email], function (User $user, string $token) {
                $user->notify(new ResetAccountPassword($token));
            });
        });
    }

    public function reset(array $credentials): bool
    {
        return DB::transaction(function () use ($credentials) {
            // Validate AND consume under the same user lock: concurrent use cannot reset twice.
            $user = User::query()->where('email', $credentials['email'])->lockForUpdate()->first();
            if (! $user || $user->status === UserStatus::DISABLED) {
                return false;
            }
            $status = Password::broker('users')->reset($credentials, function (User $user, string $password) {
                $user->forceFill(['password' => Hash::make($password)])->save();
                $user->tokens()->delete();
                app(AuditLogger::class)->log(AuditEvent::AU_05, 'user', $user->id, $user,
                    ['event' => 'password_reset', 'status' => $user->status->value], 'Đặt lại mật khẩu qua email');
            });

            return $status === Password::PASSWORD_RESET;
        }, 3);
    }
}
