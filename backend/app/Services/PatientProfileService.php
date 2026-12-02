<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Exceptions\Profile\ProfileDeletionBlockedException;
use App\Models\PatientConsent;
use App\Models\PatientProfile;
use App\Models\User;
use App\Support\DataMasker;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PatientProfileService
{
    public function __construct(
        protected ?AuditLogger $auditLogger = null
    ) {}

    protected function audit(): AuditLogger
    {
        return $this->auditLogger ??= app(AuditLogger::class);
    }

    /**
     * Các trạng thái lịch khám đang xử lý hoặc giữ chỗ, ngăn không cho xóa hồ sơ (mã lỗi EX-PRF-06)
     */
    protected const BLOCKING_BOOKING_STATUSES = [
        'pending_payment',
        'pending_approval',
        'confirmed',
        'checked_in',
    ];

    /**
     * Danh sách hồ sơ chưa xóa của người dùng
     */
    public function listProfiles(User $user): Collection
    {
        return $user->patientProfiles()
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Tạo hồ sơ mới kèm theo bằng chứng Consent
     */
    public function createProfile(User $user, array $data, string $ip, ?string $userAgent): PatientProfile
    {
        return DB::transaction(function () use ($user, $data, $ip, $userAgent) {
            $maxProfiles = (int) config('medsi.max_profiles_per_user', 10);
            $currentCount = $user->patientProfiles()->count();

            if ($currentCount >= $maxProfiles) {
                throw ValidationException::withMessages([
                    'profile_limit' => "Mỗi tài khoản chỉ được phép tạo tối đa {$maxProfiles} hồ sơ.",
                ]);
            }

            $isDefault = (bool) ($data['is_default'] ?? false);
            if ($currentCount === 0 || $isDefault) {
                if ($isDefault) {
                    $user->patientProfiles()->update(['is_default' => false]);
                }
                $isDefault = true;
            }

            $profile = $user->patientProfiles()->create([
                'full_name' => $data['full_name'],
                'dob' => $data['dob'],
                'gender' => $data['gender'],
                'phone' => $data['phone'] ?? null,
                'relationship' => $data['relationship'],
                'identity_card_number' => $data['identity_card_number'] ?? null,
                'health_insurance_code' => $data['health_insurance_code'] ?? null,
                'guardian_name' => $data['guardian_name'] ?? null,
                'guardian_phone' => $data['guardian_phone'] ?? null,
                'guardian_relationship' => $data['guardian_relationship'] ?? null,
                'is_default' => $isDefault,
            ]);

            // Ghi nhận bằng chứng đồng ý điều khoản
            $consent = PatientConsent::create([
                'user_id' => $user->id,
                'patient_profile_id' => $profile->id,
                'policy_version' => config('medsi.policy_version', 'v1.0'),
                'is_agreed' => true,
                'agreed_at' => now(),
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);

            $this->audit()->log(
                AuditEvent::AU_06,
                'patient_profile',
                $profile->id,
                $user,
                [
                    'relationship' => $profile->relationship,
                    'is_default' => (bool) $profile->is_default,
                    'has_guardian' => $profile->guardian_name !== null,
                ],
                'Tạo hồ sơ bệnh nhân mới',
                $ip
            );

            $this->audit()->log(
                AuditEvent::AU_09,
                'patient_consent',
                $consent->id,
                $user,
                [
                    'patient_profile_id' => $profile->id,
                    'policy_version' => $consent->policy_version,
                    'is_agreed' => true,
                ],
                'Xác nhận đồng ý xử lý dữ liệu hồ sơ',
                $ip
            );

            return $profile;
        });
    }

    /**
     * Cập nhật thông tin hồ sơ
     */
    public function updateProfile(PatientProfile $profile, array $data, ?User $actor = null, ?string $ip = null): PatientProfile
    {
        return DB::transaction(function () use ($profile, $data, $actor, $ip) {
            if (!empty($data['is_default'])) {
                PatientProfile::where('user_id', $profile->user_id)
                    ->where('id', '<>', $profile->id)
                    ->update(['is_default' => false]);
            }

            $profile->update($data);

            $this->audit()->log(
                AuditEvent::AU_07,
                'patient_profile',
                $profile->id,
                $actor ?? $profile->user,
                ['updated_fields' => array_keys($data)],
                'Cập nhật hồ sơ bệnh nhân',
                $ip
            );

            return $profile->fresh();
        });
    }

    /**
     * Xóa hồ sơ theo chính sách 3 kịch bản:
     * 1. Lịch khám đang chờ -> Chặn với lỗi EX-PRF-06
     * 2. Đã từng có lịch sử khám -> Xóa mềm (soft delete)
     * 3. Chưa từng đặt lịch -> Xóa cứng (hard delete), giữ nguyên consent và audit logs
     */
    public function deleteProfile(PatientProfile $profile, ?User $actor = null, ?string $ip = null): array
    {
        return DB::transaction(function () use ($profile, $actor, $ip) {
            $profileId = $profile->id;
            $actingUser = $actor ?? $profile->user;

            // 1. Kiểm tra lịch khám đang chờ
            $hasActiveBooking = $profile->bookings()
                ->whereIn('status', self::BLOCKING_BOOKING_STATUSES)
                ->exists();

            if ($hasActiveBooking) {
                throw new ProfileDeletionBlockedException(
                    'Hồ sơ đang có lịch khám chờ xử lý, không thể xóa.',
                    'EX-PRF-06'
                );
            }

            // 2. Kiểm tra lịch sử khám
            $hasBookingHistory = $profile->bookings()->exists();

            if ($hasBookingHistory) {
                $profile->delete();

                $this->audit()->log(
                    AuditEvent::AU_08,
                    'patient_profile',
                    $profileId,
                    $actingUser,
                    ['action' => 'soft_deleted', 'has_booking_history' => true],
                    'Lưu trữ mềm hồ sơ đã từng có lịch khám',
                    $ip
                );

                return [
                    'action' => 'soft_deleted',
                    'message' => 'Đã xóa hồ sơ thành công! Dữ liệu lịch sử khám trước đây vẫn được lưu trữ bảo mật theo quy định y tế.',
                ];
            }

            // 3. Chưa từng đặt lịch khám: Xóa hoàn toàn
            // Bản ghi consent và audit_logs không có foreign key cứng nên vẫn được bảo lưu đối soát
            $profile->forceDelete();

            $this->audit()->log(
                AuditEvent::AU_08,
                'patient_profile',
                $profileId,
                $actingUser,
                ['action' => 'hard_deleted', 'has_booking_history' => false],
                'Xóa cứng hồ sơ chưa từng có lịch khám (giữ consent và audit)',
                $ip
            );

            return [
                'action' => 'hard_deleted',
                'message' => 'Đã xóa hồ sơ thành công!',
            ];
        });
    }

    /**
     * Khôi phục hồ sơ đã xóa mềm (restore)
     */
    public function restoreProfile(int $id, User $user, ?string $ip = null): PatientProfile
    {
        $profile = PatientProfile::onlyTrashed()
            ->where('user_id', $user->id)
            ->findOrFail($id);

        $profile->restore();

        $this->audit()->log(
            AuditEvent::AU_07,
            'patient_profile',
            $profile->id,
            $user,
            ['action' => 'restored'],
            'Khôi phục hồ sơ đã lưu trữ mềm',
            $ip
        );

        return $profile;
    }

    /**
     * Hỗ trợ rút đồng ý điều khoản dữ liệu (ghi nhận revoked_at, không xóa bản ghi)
     */
    public function revokeConsent(PatientProfile $profile, User $user, ?string $ip = null): PatientConsent
    {
        $consent = PatientConsent::where('patient_profile_id', $profile->id)
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->latest('id')
            ->firstOrFail();

        $consent->update(['revoked_at' => now()]);

        $this->audit()->log(
            AuditEvent::AU_09,
            'patient_consent',
            $consent->id,
            $user,
            [
                'patient_profile_id' => $profile->id,
                'revoked_at' => $consent->revoked_at?->toIso8601String(),
            ],
            'Rút đồng ý xử lý dữ liệu hồ sơ',
            $ip
        );

        return $consent;
    }

    /**
     * Hàm makePatientSnapshot(profile) trả JSON đã che cho Hoài Bảo và Tuấn Anh
     */
    public function makePatientSnapshot(PatientProfile $profile): array
    {
        return $profile->makePatientSnapshot();
    }
}
