<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Services\PasswordRecoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class PasswordRecoveryController extends Controller
{
    public function forgot(Request $request, PasswordRecoveryService $recovery): JsonResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email' => ['required', 'email', 'max:150']]);
        // Do not silently log recovery secrets instead of delivering email in production.
        if (app()->environment('production') && in_array(config('mail.default'), ['log', 'array', 'failover'], true)) {
            return response()->json(['message' => 'Chưa thể gửi email khôi phục. Vui lòng thử lại sau.'], 503);
        }
        try {
            $recovery->sendLink($data['email']);
        } catch (Throwable) {
            // SMTP errors can contain recipient data. Never log exception payloads or reset links.
            Log::warning('Password recovery email delivery failed.');
        }

        return response()->json(['message' => 'Nếu email thuộc tài khoản được hỗ trợ, bạn sẽ nhận được liên kết đặt lại mật khẩu. Vui lòng kiểm tra cả thư rác.']);
    }

    public function reset(Request $request, PasswordRecoveryService $recovery): JsonResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150'], 'token' => ['required', 'string', 'max:256'],
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed'],
        ]);
        if (! $recovery->reset($data)) {
            return response()->json(['message' => 'Liên kết không hợp lệ hoặc đã hết hạn. Vui lòng yêu cầu liên kết mới.'], 422);
        }

        return response()->json(['message' => 'Đặt lại mật khẩu thành công. Vui lòng đăng nhập bằng mật khẩu mới.']);
    }
}
