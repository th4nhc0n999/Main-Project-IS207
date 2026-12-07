<?php

namespace App\Http\Controllers\Api\Auth;

use App\Enums\AuditEvent;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    /**
     * Handle patient registration (AU-01).
     */
    public function register(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        return DB::transaction(function () use ($validated, $auditLogger) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'password' => Hash::make($validated['password']),
                'phone' => $validated['phone'] ?? null,
                'role' => 'patient',
                'status' => UserStatus::ACTIVE,
                'hospital_id' => null,
                'failed_login_count' => 0,
            ]);

            $token = $user->createToken('auth-token')->plainTextToken;

            $auditLogger->log(
                AuditEvent::AU_01,
                'user',
                $user->id,
                $user,
                ['email' => $user->email, 'role' => 'patient'],
                'Bệnh nhân đăng ký tài khoản mới'
            );

            $userData = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'status' => 'active',
                'hospital_id' => null,
            ];

            return response()->json([
                'message' => 'Đăng ký tài khoản thành công.',
                'token' => $token,
                'user' => $userData,
                'data' => [
                    'token' => $token,
                    'user' => $userData,
                ],
            ], Response::HTTP_CREATED);
        });
    }

    /**
     * Handle user login with rate limiting (5 attempts in 60s) and 15-minute lockout (S4-11, E16).
     */
    public function login(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower(trim($validated['email']));
        $key = 'login_rate:'.md5($email);

        return DB::transaction(function () use ($email, $key, $validated, $auditLogger) {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            $correctPassword = $user && Hash::check($validated['password'], $user->password);
            $generic = fn () => response()->json(['message' => 'Thông tin đăng nhập không chính xác.'], 401);
            if ($user?->status === UserStatus::DISABLED) {
                $auditLogger->log(AuditEvent::AU_03, 'user', $user->id, 'system', ['event' => 'login_denied']);

                return $generic();
            }
            if ($user?->status === UserStatus::LOCKED) {
                if (! $user->locked_until || now()->lt($user->locked_until)) {
                    $auditLogger->log(AuditEvent::AU_03, 'user', $user->id, 'system', ['event' => 'locked_login_denied']);
                    if (! $correctPassword) {
                        return $generic();
                    }
                    $minutes = $user->locked_until ? max(1, (int) ceil(now()->diffInSeconds($user->locked_until) / 60)) : 15;

                    return response()->json(['message' => "Tài khoản đang bị tạm khóa. Vui lòng thử lại sau {$minutes} phút.",
                        'status' => 'locked', 'remaining_minutes' => $minutes], 403);
                }
                // Preserve first-login activation across a temporary lock using its audit evidence.
                $lastLock = DB::table('audit_logs')->where('action', AuditEvent::AU_03->value)
                    ->where('entity_type', 'user')->where('entity_id', $user->id)
                    ->where('changes->event', 'account_locked')->latest('id')->value('changes');
                $previous = $lastLock ? (json_decode($lastLock, true)['previous_status'] ?? 'active') : 'active';
                $user->status = $previous === 'pending' ? UserStatus::PENDING : UserStatus::ACTIVE;
                $user->locked_until = null;
                $user->failed_login_count = 0;
                $user->save();
                RateLimiter::clear($key);
            }
            if (! $correctPassword) {
                $attempts = RateLimiter::hit($key, (int) config('medsi.login_window_seconds', 60));
                $changes = ['email' => $email, 'attempts' => $attempts];
                if ($user) {
                    $user->failed_login_count = $attempts;
                    if ($attempts >= (int) config('medsi.login_max_attempts', 5)) {
                        $changes['event'] = 'account_locked';
                        $changes['previous_status'] = $user->status->value;
                        $user->status = UserStatus::LOCKED;
                        $user->locked_until = now()->addMinutes((int) config('medsi.lock_minutes', 15));
                        $changes['locked_until'] = $user->locked_until->toIso8601String();
                        $user->tokens()->delete();
                    }
                    $user->save();
                }
                $auditLogger->log(AuditEvent::AU_03, 'user', $user?->id, 'system', $changes);

                return $generic();
            }
            RateLimiter::clear($key);
            $user->failed_login_count = 0;
            $user->locked_until = null;
            $user->save();
            $token = $user->createToken('auth-token')->plainTextToken;
            $auditLogger->log(AuditEvent::AU_02, 'user', $user->id, $user,
                ['email' => $email, 'role' => $user->role, 'status' => $user->status->value]);
            $pending = $user->status === UserStatus::PENDING;
            $data = ['id' => $user->id, 'name' => $user->name, 'email' => $email,
                'role' => $user->role, 'status' => $user->status->value,
                'hospital_id' => $user->hospital_id, 'require_password_change' => $pending];

            return response()->json(['message' => $pending ? 'Tài khoản cần đổi mật khẩu trong lần đầu đăng nhập.' : 'Đăng nhập thành công.',
                'token' => $token, 'user' => $data, 'data' => ['token' => $token, 'user' => $data]]);
        }, 5);
    }

    /**
     * Get the authenticated user's profile (AU-02 session check).
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        $userData = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'status' => $user->status instanceof UserStatus ? $user->status->value : $user->status,
            'hospital_id' => $user->hospital_id,
        ];

        return response()->json([
            'user' => $userData,
            'data' => [
                'user' => $userData,
            ],
        ]);
    }

    /**
     * Update authenticated user's basic account info (name, optional phone).
     */
    public function updateAccount(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'regex:/^(0[3|5|7|8|9])[0-9]{8}$/'],
        ]);

        return DB::transaction(function () use ($request, $validated, $auditLogger) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $user->name = trim($validated['name']);
            $user->phone = $validated['phone'] ?? null;
            $user->save();

            $auditLogger->log(
                AuditEvent::AU_20,
                'user',
                $user->id,
                $user,
                ['updated_fields' => array_keys($validated)],
                'Cập nhật thông tin tài khoản cá nhân',
                $request->ip()
            );

            $userData = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'status' => $user->status instanceof UserStatus ? $user->status->value : (string) $user->status,
                'hospital_id' => $user->hospital_id,
            ];

            return response()->json([
                'message' => 'Cập nhật thông tin tài khoản thành công!',
                'user' => $userData,
                'data' => [
                    'user' => $userData,
                ],
            ]);
        });
    }

    /**
     * Handle user logout (AU-04).
     */
    public function logout(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        return DB::transaction(function () use ($request, $auditLogger) {
            $user = $request->user();
            $token = $user->currentAccessToken();
            $tokenId = $token?->getKey();
            $token?->delete();
            $auditLogger->log(AuditEvent::AU_04, 'user', $user->id, $user,
                ['user_id' => $user->id, 'token_id' => $tokenId], 'Đăng xuất hệ thống');

            return response()->json(['message' => 'Đăng xuất thành công.']);
        });
    }

    /**
     * Handle first-time login password change to activate doctor/user account (S4-12, AU-05).
     */
    public function firstLoginChangePassword(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);

        return DB::transaction(function () use ($request, $validated, $auditLogger) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            if (! Hash::check($validated['current_password'], $user->password)) {
                return response()->json([
                    'message' => 'Mật khẩu hiện tại không chính xác.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            abort_unless($user->role === 'doctor' && $user->status === UserStatus::PENDING, 403);

            $user->password = Hash::make($validated['new_password']);
            $user->status = UserStatus::ACTIVE;
            $user->save();
            $currentToken = $request->user()->currentAccessToken();
            $user->tokens()->when($currentToken?->getKey(), fn ($query, $id) => $query->where('id', '<>', $id))->delete();

            $auditLogger->log(
                AuditEvent::AU_05,
                'user',
                $user->id,
                $user,
                ['status' => 'active'],
                'Đổi mật khẩu lần đầu thành công, kích hoạt tài khoản'
            );

            return response()->json([
                'message' => 'Đổi mật khẩu thành công. Tài khoản đã được kích hoạt.',
                'status' => 'active',
            ]);
        });
    }
}
