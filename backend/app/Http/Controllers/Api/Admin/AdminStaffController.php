<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\AuditEvent;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AdminStaffController extends Controller
{
    /**
     * Danh sách tài khoản nhân viên tiếp nhận (staff) gắn theo bệnh viện.
     */
    public function index(): JsonResponse
    {
        $staff = User::query()
            ->where('role', 'staff')
            ->with('hospital:id,name,city')
            ->latest('id')
            ->get(['id', 'name', 'email', 'phone', 'role', 'status', 'hospital_id', 'created_at']);

        return response()->json(['data' => $staff]);
    }

    /**
     * Quản trị viên cấp tài khoản nhân viên tiếp nhận theo bệnh viện (trạng thái pending, buộc đổi mật khẩu lần đầu).
     */
    public function createStaffAccount(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validate([
            'hospital_id' => ['required', 'integer', 'exists:hospitals,id'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        $admin = $request->user();

        return DB::transaction(function () use ($validated, $admin, $auditLogger) {
            $hospital = DB::table('hospitals')
                ->where('id', $validated['hospital_id'])
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if (! $hospital) {
                return response()->json(['message' => 'Không tìm thấy bệnh viện.'], Response::HTTP_NOT_FOUND);
            }

            $user = User::create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'password' => Hash::make($validated['password']),
                'phone' => isset($validated['phone']) && trim((string) $validated['phone']) !== ''
                    ? trim((string) $validated['phone'])
                    : null,
                'role' => 'staff',
                'status' => UserStatus::PENDING,
                'hospital_id' => $hospital->id,
                'failed_login_count' => 0,
            ]);

            $auditLogger->log(
                AuditEvent::AU_20,
                'user',
                $user->id,
                $admin,
                [
                    'hospital_id' => $hospital->id,
                    'target_user_id' => $user->id,
                    'action' => 'create_staff_account',
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'status' => 'pending',
                ],
                'Quản trị viên tạo tài khoản nhân viên tiếp nhận'
            );

            return response()->json([
                'message' => 'Tạo tài khoản nhân viên tiếp nhận thành công. Nhân viên cần đổi mật khẩu khi đăng nhập lần đầu.',
                'staff' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'hospital_id' => $hospital->id,
                    'hospital_name' => $hospital->name,
                    'status' => 'pending',
                ],
            ], Response::HTTP_CREATED);
        });
    }
}
