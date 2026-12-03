<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        $status = $user->status instanceof UserStatus ? $user->status : UserStatus::from((string) $user->status);

        // Status is pending: user must change password first
        if ($status === UserStatus::PENDING) {
            // Allow password change routes and logout
            if (! $request->is('api/auth/first-login-change-password') && ! $request->is('api/auth/logout') && ! $request->is('api/auth/me')) {
                return response()->json([
                    'message' => 'Tài khoản cần đổi mật khẩu trong lần đầu đăng nhập.',
                    'status' => 'pending',
                    'require_password_change' => true,
                ], Response::HTTP_FORBIDDEN);
            }

            return $next($request);
        }

        if ($status === UserStatus::LOCKED) {
            $minutes = $user->locked_until ? max(0, (int) ceil(now()->diffInSeconds($user->locked_until) / 60)) : 15;

            return response()->json([
                'message' => 'Vui lòng đăng nhập lại sau thời gian khóa.',
                'status' => 'locked',
                'remaining_minutes' => $minutes,
            ], 403);
        }

        // Status is disabled
        if ($status === UserStatus::DISABLED) {
            return response()->json([
                'message' => 'Tài khoản đã bị vô hiệu hóa.',
                'status' => 'disabled',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
