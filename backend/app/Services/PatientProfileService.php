<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Exceptions\Profile\ProfileDeletionBlockedException;
use App\Models\PatientConsent;
use App\Models\PatientProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PatientProfileService
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Các trạng thái lịch khám đang chờ thanh toán, chờ duyệt hoặc đã xác nhận, ngăn không cho xóa hồ sơ (mã lỗi EX-PRF-06)
     */
    protected const BLOCKING_BOOKING_STATUSES = [
        'pending_payment',
        'pending_approval',
        'confirmed',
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
     * Danh sách hồ sơ đã xóa mềm (lưu trữ) của người dùng
     */
    public function listArchivedProfiles(User $user): Collection
    {
        return PatientProfile::onlyTrashed()
            ->where('user_id', $user->id)
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Tạo hồ sơ mới kèm theo bằng chứng Consent
     */
    public function createProfile(User $user, array $data, string $ip, ?string $userAgent): PatientProfile
    {
        return DB::transaction(function () use ($user, $data, $ip, $userAgent) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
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

            try {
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
                    ...array_intersect_key($data, array_flip([
                        'province', 'district', 'ward', 'address', 'ethnicity', 'occupation', 'email',
                        'identity_card_issue_place', 'identity_card_expiry_date',
                    ])),
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                $this->handleProfileUniqueViolation(
                    $exception,
                    $user->id,
                    $data['identity_card_number'] ?? null,
                    true
                );
            }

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

            $this->auditLogger->log(AuditEvent::AU_06, 'patient_profile', $profile->id, $user, [
                'profile_id' => $profile->id,
                'relationship' => $profile->relationship,
                'is_default' => (bool) $profile->is_default,
                'has_guardian' => $profile->guardian_name !== null,
            ]);
            $this->auditLogger->log(AuditEvent::AU_09, 'patient_consent', $consent->id, $user,
                ['profile_id' => $profile->id, 'policy_version' => $consent->policy_version, 'is_agreed' => true], null, $ip);

            return $profile;
        });
    }

    /**
     * Cập nhật thông tin hồ sơ
     */
    public function updateProfile(PatientProfile $profile, array $data): PatientProfile
    {
        return DB::transaction(function () use ($profile, $data) {
            User::query()->whereKey($profile->user_id)->lockForUpdate()->firstOrFail();
            if (! empty($data['is_default'])) {
                PatientProfile::where('user_id', $profile->user_id)
                    ->where('id', '<>', $profile->id)
                    ->update(['is_default' => false]);
            }

            try {
                $profile->update($data);
            } catch (UniqueConstraintViolationException $exception) {
                $this->handleProfileUniqueViolation(
                    $exception,
                    (int) $profile->user_id,
                    $data['identity_card_number'] ?? $profile->identity_card_number,
                    false,
                    (int) $profile->id
                );
            }
            $this->auditLogger->log(AuditEvent::AU_07, 'patient_profile', $profile->id, auth()->user() ?? $profile->user, [
                'profile_id' => $profile->id,
                'updated_fields' => array_keys($data),
            ]);

            return $profile->fresh();
        });
    }

    /**
     * Xóa hồ sơ theo chính sách 3 kịch bản:
     * 1. Lịch khám đang chờ -> Chặn với lỗi EX-PRF-06
     * 2. Đã từng có lịch sử khám -> Xóa mềm (soft delete)
     * 3. Chưa từng đặt lịch -> Xóa cứng (hard delete), giữ nguyên consent và audit logs
     */
    public function deleteProfile(PatientProfile $profile, User $actor): array
    {
        return DB::transaction(function () use ($profile, $actor) {
            $profile = PatientProfile::query()->lockForUpdate()->findOrFail($profile->id);

            // 1. Kiểm tra lịch khám đang chờ
            $hasActiveBooking = $profile->bookings()
                ->whereIn('status', self::BLOCKING_BOOKING_STATUSES)
                ->exists();

            if ($hasActiveBooking) {
                throw new ProfileDeletionBlockedException(
                    'Không thể xóa hồ sơ vì đang có lịch khám chờ thanh toán, chờ duyệt hoặc đã xác nhận. Vui lòng hoàn tất hoặc hủy lịch trước khi xóa.',
                    'EX-PRF-06'
                );
            }

            // Hồ sơ có lịch sử khám được xóa mềm. Consent được giữ lại cả khi xóa cứng.
            $archive = $profile->bookings()->exists();
            $deleted = $archive ? $profile->delete() : $profile->forceDelete();
            if (! $deleted) {
                throw new RuntimeException('Không thể xóa hồ sơ bệnh nhân.');
            }

            $this->auditLogger->log(AuditEvent::AU_08, 'patient_profile', $profile->id, $actor, [
                'profile_id' => $profile->id,
                'action_type' => $archive ? 'archive' : 'delete',
            ]);

            return [
                'action' => $archive ? 'soft_deleted' : 'hard_deleted',
                'message' => $archive
                    ? 'Đã xóa hồ sơ thành công! Dữ liệu lịch sử khám trước đây vẫn được lưu trữ bảo mật theo quy định y tế.'
                    : 'Đã xóa hồ sơ thành công!',
            ];
        });
    }

    /**
     * Khôi phục hồ sơ đã xóa mềm (restore)
     */
    public function restoreProfile(int $id, User $user): PatientProfile
    {
        return DB::transaction(function () use ($id, $user) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($user->patientProfiles()->count() >= (int) config('medsi.max_profiles_per_user', 10)) {
                throw ValidationException::withMessages(['profile_limit' => 'Đã đạt giới hạn hồ sơ đang dùng.']);
            }
            $profile = PatientProfile::onlyTrashed()->where('user_id', $user->id)->lockForUpdate()->findOrFail($id);
            $profile->is_default = ! $user->patientProfiles()->where('is_default', true)->exists();
            $profile->restore();
            $profile->save();
            $this->auditLogger->log(AuditEvent::AU_07, 'patient_profile', $profile->id, $user, ['action_type' => 'restore']);

            return $profile;
        });
    }

    /**
     * Hỗ trợ rút đồng ý điều khoản dữ liệu (ghi nhận revoked_at, không xóa bản ghi)
     */
    public function revokeConsent(PatientProfile $profile, User $user): PatientConsent
    {
        $consent = PatientConsent::where('patient_profile_id', $profile->id)
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->latest('id')
            ->firstOrFail();

        return DB::transaction(function () use ($consent, $profile, $user) {
            $consent->update(['revoked_at' => now()]);
            $this->auditLogger->log(AuditEvent::AU_09, 'patient_consent', $consent->id, $user,
                ['profile_id' => $profile->id, 'policy_version' => $consent->policy_version, 'is_agreed' => false]);

            return $consent;
        });
    }

    /**
     * Hàm makePatientSnapshot(profile) trả JSON đã che cho Hoài Bảo và Tuấn Anh
     */
    public function makePatientSnapshot(PatientProfile $profile): array
    {
        return $profile->makePatientSnapshot();
    }

    /**
     * Chuyển đổi lỗi trùng unique CCCD thành ValidationException (422) thân thiện theo hướng A.
     */
    private function handleProfileUniqueViolation(
        UniqueConstraintViolationException $exception,
        int $userId,
        ?string $cccd,
        bool $isCreate,
        ?int $ignoreId = null
    ): never {
        $message = $exception->getMessage();
        if (! str_contains($message, 'uq_profile_user_cccd') && ! str_contains($message, 'identity_card_number')) {
            throw $exception;
        }

        $normalized = trim((string) ($cccd ?? ''));
        $isArchived = $normalized !== '' && PatientProfile::onlyTrashed()
            ->where('user_id', $userId)
            ->when($ignoreId, fn ($query, $id) => $query->where('id', '<>', $id))
            ->where('identity_card_number', $normalized)
            ->exists();

        if ($isArchived) {
            throw ValidationException::withMessages([
                'identity_card_number' => $isCreate
                    ? 'Số CCCD/Định danh này đang thuộc một hồ sơ đã lưu trữ. Vui lòng khôi phục hồ sơ cũ trong mục "Hồ sơ đã lưu trữ" thay vì tạo mới.'
                    : 'Số CCCD/Định danh này đang thuộc một hồ sơ đã lưu trữ. Vui lòng khôi phục hồ sơ cũ trong mục "Hồ sơ đã lưu trữ" thay vì dùng lại số này.',
            ]);
        }

        throw ValidationException::withMessages([
            'identity_card_number' => 'Số CCCD/Định danh này đã tồn tại trong danh sách hồ sơ của bạn.',
        ]);
    }
}
