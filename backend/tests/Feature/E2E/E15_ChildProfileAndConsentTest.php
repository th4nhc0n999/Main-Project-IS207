<?php

namespace Tests\Feature\E2E;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Doctor;
use App\Models\PatientConsent;
use App\Models\PatientProfile;
use App\Models\Slot;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class E15_ChildProfileAndConsentTest extends TestCase
{
    use RefreshDatabase;

    private function baseContact(): array
    {
        return [
            'province' => 'Thành phố Hồ Chí Minh',
            'district' => 'Quận 1',
            'ward' => 'Phường Bến Nghé',
            'ethnicity' => 'Kinh',
        ];
    }

    private function cccdDetails(): array
    {
        return [
            'identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH',
            'identity_card_expiry_date' => now()->addYears(10)->format('Y-m-d'),
        ];
    }

    public function test_e15_child_profile_requires_guardian_consent_and_returns_masked_data(): void
    {
        // Setup: Khởi tạo tài khoản bệnh nhân mới
        $patientUser = User::factory()->create([
            'role' => 'patient',
        ]);
        Sanctum::actingAs($patientUser);

        $childDob = now()->subYears(8)->format('Y-m-d');

        // BƯỚC 1: Thử lưu hồ sơ người chưa thành niên (< 18 tuổi) mà KHÔNG có thông tin người giám hộ -> Lỗi 422
        $responseNoGuardian = $this->postJson('/api/patient-profiles', $this->baseContact() + [
            'full_name' => 'Nguyễn Văn Bé',
            'dob' => $childDob,
            'gender' => 'male',
            'relationship' => 'Con',
            'consent_agreed' => true,
        ]);

        $responseNoGuardian->assertStatus(422)
            ->assertJsonValidationErrors(['guardian_name', 'guardian_phone', 'guardian_relationship']);

        // BƯỚC 2: Thử lưu hồ sơ có người giám hộ nhưng KHÔNG có Consent -> Lỗi 422
        $responseNoConsent = $this->postJson('/api/patient-profiles', $this->baseContact() + [
            'full_name' => 'Nguyễn Văn Bé',
            'dob' => $childDob,
            'gender' => 'male',
            'relationship' => 'Con',
            'guardian_name' => 'Nguyễn Văn Cha',
            'guardian_phone' => '0901234567',
            'guardian_relationship' => 'Bố',
            'consent_agreed' => false,
        ]);

        $responseNoConsent->assertStatus(422)
            ->assertJsonValidationErrors(['consent_agreed']);

        // BƯỚC 3: Cung cấp đầy đủ thông tin giám hộ + CCCD kèm nơi cấp/hết hạn + BHYT + Đồng ý điều khoản -> Thành công HTTP 201
        $validPayload = $this->baseContact() + $this->cccdDetails() + [
            'full_name' => 'Nguyễn Văn Bé',
            'dob' => $childDob,
            'gender' => 'male',
            'relationship' => 'Con',
            'identity_card_number' => '001099123456',
            'phone' => '0912345678',
            'health_insurance_code' => 'DN4010123456789',
            'guardian_name' => 'Nguyễn Văn Cha',
            'guardian_phone' => '0901234567',
            'guardian_relationship' => 'Bố',
            'consent_agreed' => true,
        ];

        $responseSuccess = $this->postJson('/api/patient-profiles', $validPayload);

        $responseSuccess->assertStatus(201);
        $createdId = $responseSuccess->json('data.id');

        // BƯỚC 4: Kiểm tra bản ghi bằng chứng Consent trong CSDL (đúng 1 bản ghi)
        $this->assertEquals(
            1,
            PatientConsent::where('patient_profile_id', $createdId)->count(),
            'Kỳ vọng chỉ tồn tại đúng 1 bản ghi consent cho hồ sơ này.'
        );

        $this->assertDatabaseHas('patient_consents', [
            'user_id' => $patientUser->id,
            'patient_profile_id' => $createdId,
            'is_agreed' => true,
            'revoked_at' => null,
        ]);

        // BƯỚC 5: Kiểm tra dữ liệu nhạy cảm được che mờ (Masked): CCCD, BHYT, SĐT
        $responseData = $responseSuccess->json('data');

        // CCCD: che mờ
        $this->assertNotEquals('001099123456', $responseData['identity_card_number']);
        $this->assertStringContainsString('****', $responseData['identity_card_number']);

        // SĐT bệnh nhân: che mờ
        $this->assertNotEquals('0912345678', $responseData['phone']);
        $this->assertStringContainsString('*****', $responseData['phone']);

        // SĐT giám hộ: che mờ
        $this->assertNotEquals('0901234567', $responseData['guardian_phone']);
        $this->assertStringContainsString('*****', $responseData['guardian_phone']);

        // BHYT: che mờ
        $this->assertNotEquals('DN4010123456789', $responseData['health_insurance_code']);
        $this->assertStringContainsString('*****', $responseData['health_insurance_code']);

        // BƯỚC 6: Kiểm tra hàm makePatientSnapshot(profile)
        $profile = PatientProfile::findOrFail($createdId);
        $snapshot = $profile->makePatientSnapshot();

        $this->assertEquals($createdId, $snapshot['profile_id']);
        $this->assertStringContainsString('****', $snapshot['identity_card_number']);
        $this->assertStringContainsString('*****', $snapshot['phone']);
        $this->assertStringContainsString('*****', $snapshot['health_insurance_code']);

        // BƯỚC 7: Kiểm tra ghi nhận audit_logs (AU-06, AU-09) và không rò rỉ PII / dữ liệu nhạy cảm
        $consent = PatientConsent::where('patient_profile_id', $createdId)->firstOrFail();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'AU-06',
            'entity_type' => 'patient_profile',
            'entity_id' => $createdId,
            'actor_id' => $patientUser->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'AU-09',
            'entity_type' => 'patient_consent',
            'entity_id' => $consent->id,
            'actor_id' => $patientUser->id,
        ]);

        $auditChangesDump = DB::table('audit_logs')
            ->where('actor_id', $patientUser->id)
            ->pluck('changes')
            ->implode(' ');
        $this->assertStringNotContainsString('Nguyễn Văn Bé', $auditChangesDump);
        $this->assertStringNotContainsString('Nguyễn Văn Cha', $auditChangesDump);
        $this->assertStringNotContainsString('001099123456', $auditChangesDump);
        $this->assertStringNotContainsString('DN4010123456789', $auditChangesDump);
        $this->assertStringNotContainsString('0912345678', $auditChangesDump);
        $this->assertStringNotContainsString('0901234567', $auditChangesDump);
    }

    public function test_e15_edge_case_age_boundaries_at_14_and_18_years(): void
    {
        $patientUser = User::factory()->create(['role' => 'patient']);
        Sanctum::actingAs($patientUser);
        $today = now(config('app.timezone', 'Asia/Ho_Chi_Minh'));

        // 1. 13 tuổi 364 ngày -> Cần giám hộ (< 18), CHƯA bắt buộc CCCD và thông tin trên CCCD (< 14)
        $under14Dob = $today->copy()->subYears(14)->addDay()->format('Y-m-d');
        $this->postJson('/api/patient-profiles', [
            'full_name' => 'Nguyễn Văn Thiếu 14',
            'dob' => $under14Dob,
            'gender' => 'male',
            'relationship' => 'Con',
            'consent_agreed' => true,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['guardian_name', 'guardian_phone', 'guardian_relationship'])
            ->assertJsonMissingValidationErrors(['identity_card_number', 'identity_card_issue_place', 'identity_card_expiry_date', 'province', 'district', 'ward', 'ethnicity']);

        // Dưới 14 tuổi nếu chủ động nhập số CCCD thì vẫn bắt buộc nơi cấp, ngày hết hạn, địa chỉ 3 cấp & dân tộc
        $this->postJson('/api/patient-profiles', [
            'full_name' => 'Nguyễn Văn Dưới 14 Nhập CCCD Thiếu Chi Tiết',
            'dob' => $under14Dob,
            'gender' => 'male',
            'relationship' => 'Con',
            'identity_card_number' => '079213000013',
            'guardian_name' => 'Nguyễn Văn Cha',
            'guardian_phone' => '0901234567',
            'guardian_relationship' => 'Bố',
            'consent_agreed' => true,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['identity_card_issue_place', 'identity_card_expiry_date', 'province', 'district', 'ward', 'ethnicity']);

        $this->postJson('/api/patient-profiles', [
            'full_name' => 'Nguyễn Văn Dưới 14 Hợp Lệ',
            'dob' => $under14Dob,
            'gender' => 'male',
            'relationship' => 'Con',
            'guardian_name' => 'Nguyễn Văn Cha',
            'guardian_phone' => '0901234567',
            'guardian_relationship' => 'Bố',
            'consent_agreed' => true,
        ])->assertStatus(201);

        // 2. Đúng 14 tuổi 0 ngày -> Bắt buộc CẢ CCCD + 6 trường thông tin trên CCCD (>= 14) LẪN người giám hộ (< 18)
        $exactly14Dob = $today->copy()->subYears(14)->format('Y-m-d');
        $this->postJson('/api/patient-profiles', [
            'full_name' => 'Nguyễn Văn Tròn 14 Thiếu Đủ Thứ',
            'dob' => $exactly14Dob,
            'gender' => 'male',
            'relationship' => 'Con',
            'consent_agreed' => true,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['identity_card_number', 'identity_card_issue_place', 'identity_card_expiry_date', 'province', 'district', 'ward', 'ethnicity', 'guardian_name', 'guardian_phone', 'guardian_relationship']);

        $this->postJson('/api/patient-profiles', $this->baseContact() + $this->cccdDetails() + [
            'full_name' => 'Nguyễn Văn Tròn 14 Hợp Lệ',
            'dob' => $exactly14Dob,
            'gender' => 'male',
            'relationship' => 'Con',
            'identity_card_number' => '079212000014',
            'guardian_name' => 'Nguyễn Văn Cha',
            'guardian_phone' => '0901234567',
            'guardian_relationship' => 'Bố',
            'consent_agreed' => true,
        ])->assertStatus(201);

        // 3. 17 tuổi 364 ngày -> Đã có CCCD nhưng vẫn dưới 18 tuổi, BẮT BUỘC giám hộ
        $under18Dob = $today->copy()->subYears(18)->addDay()->format('Y-m-d');
        $this->postJson('/api/patient-profiles', $this->baseContact() + $this->cccdDetails() + [
            'full_name' => 'Nguyễn Văn Thiếu 1 Ngày Đủ 18',
            'dob' => $under18Dob,
            'gender' => 'male',
            'relationship' => 'Con',
            'identity_card_number' => '079208000017',
            'consent_agreed' => true,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['guardian_name', 'guardian_phone', 'guardian_relationship'])
            ->assertJsonMissingValidationErrors(['identity_card_number']);

        $this->postJson('/api/patient-profiles', $this->baseContact() + $this->cccdDetails() + [
            'full_name' => 'Nguyễn Văn 17 Hợp Lệ',
            'dob' => $under18Dob,
            'gender' => 'male',
            'relationship' => 'Con',
            'identity_card_number' => '079208000017',
            'guardian_name' => 'Nguyễn Văn Cha',
            'guardian_phone' => '0901234567',
            'guardian_relationship' => 'Bố',
            'consent_agreed' => true,
        ])->assertStatus(201);

        // 4. Đúng 18 tuổi 0 ngày -> CHỈ bắt buộc CCCD + 6 trường thông tin trên CCCD, KHÔNG bắt buộc giám hộ
        $exactly18Dob = $today->copy()->subYears(18)->format('Y-m-d');
        $this->postJson('/api/patient-profiles', [
            'full_name' => 'Nguyễn Văn Tròn 18 Thiếu CCCD',
            'dob' => $exactly18Dob,
            'gender' => 'male',
            'relationship' => 'Con',
            'consent_agreed' => true,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['identity_card_number', 'identity_card_issue_place', 'identity_card_expiry_date', 'province', 'district', 'ward', 'ethnicity'])
            ->assertJsonMissingValidationErrors(['guardian_name', 'guardian_phone', 'guardian_relationship']);

        $this->postJson('/api/patient-profiles', $this->baseContact() + $this->cccdDetails() + [
            'full_name' => 'Nguyễn Văn Đủ 18 Hợp Lệ',
            'dob' => $exactly18Dob,
            'gender' => 'male',
            'relationship' => 'Con',
            'identity_card_number' => '079208000018',
            'consent_agreed' => true,
        ])->assertStatus(201);
    }

    public function test_e15_edge_cases_duplicate_cccd_invalid_inputs_and_profile_limit(): void
    {
        $patientUser = User::factory()->create(['role' => 'patient']);
        Sanctum::actingAs($patientUser);

        // 1. Ngày sinh ở tương lai -> Lỗi 422
        $this->postJson('/api/patient-profiles', $this->baseContact() + [
            'full_name' => 'Test Future DOB',
            'dob' => now()->addDay()->format('Y-m-d'),
            'gender' => 'male',
            'relationship' => 'Bản thân',
            'consent_agreed' => true,
        ])->assertStatus(422)->assertJsonValidationErrors(['dob']);

        // 2. SĐT sai định dạng -> Lỗi 422
        $this->postJson('/api/patient-profiles', $this->baseContact() + $this->cccdDetails() + [
            'full_name' => 'Test Invalid Phone',
            'dob' => '1995-05-10',
            'gender' => 'male',
            'phone' => '12345',
            'identity_card_number' => '079095000888',
            'relationship' => 'Bản thân',
            'consent_agreed' => true,
        ])->assertStatus(422)->assertJsonValidationErrors(['phone']);

        // 3. Trùng CCCD trong cùng tài khoản -> Lỗi 422
        $this->postJson('/api/patient-profiles', $this->baseContact() + $this->cccdDetails() + [
            'full_name' => 'Hồ sơ gốc',
            'dob' => '1995-05-10',
            'gender' => 'male',
            'identity_card_number' => '079095000999',
            'relationship' => 'Bản thân',
            'consent_agreed' => true,
        ])->assertStatus(201);

        $this->postJson('/api/patient-profiles', $this->baseContact() + $this->cccdDetails() + [
            'full_name' => 'Hồ sơ trùng CCCD',
            'dob' => '1996-06-15',
            'gender' => 'female',
            'identity_card_number' => '079095000999',
            'relationship' => 'Vợ',
            'consent_agreed' => true,
        ])->assertStatus(422)->assertJsonValidationErrors(['identity_card_number']);

        // 4. Vượt quá giới hạn tối đa hồ sơ trên 1 tài khoản (mặc định 10) -> Lỗi 422
        $maxProfiles = (int) config('medsi.max_profiles_per_user', 10);
        PatientProfile::factory()->count($maxProfiles - 1)->create(['user_id' => $patientUser->id]);

        $this->postJson('/api/patient-profiles', $this->baseContact() + $this->cccdDetails() + [
            'full_name' => 'Hồ sơ vượt giới hạn',
            'dob' => '1998-01-01',
            'gender' => 'male',
            'identity_card_number' => '079098000999',
            'relationship' => 'Khác',
            'consent_agreed' => true,
        ])->assertStatus(422)->assertJsonValidationErrors(['profile_limit']);
    }

    public function test_e15_authorization_other_user_cannot_access_modify_or_unmask_profile(): void
    {
        $owner = User::factory()->create(['role' => 'patient']);
        $otherUser = User::factory()->create(['role' => 'patient']);

        Sanctum::actingAs($owner);
        $createResp = $this->postJson('/api/patient-profiles', $this->baseContact() + $this->cccdDetails() + [
            'full_name' => 'Hồ sơ riêng tư',
            'dob' => '1994-03-12',
            'gender' => 'male',
            'phone' => '0912345678',
            'identity_card_number' => '079095111222',
            'relationship' => 'Bản thân',
            'consent_agreed' => true,
        ])->assertStatus(201);

        $profileId = $createResp->json('data.id');

        // Chủ sở hữu xem bình thường -> che dữ liệu; xem mode=edit -> hiện dữ liệu gốc để sửa
        $masked = $this->getJson("/api/patient-profiles/{$profileId}")->assertStatus(200)->json('data');
        $this->assertNotEquals('079095111222', $masked['identity_card_number']);
        $this->assertNotEquals('0912345678', $masked['phone']);

        $unmasked = $this->getJson("/api/patient-profiles/{$profileId}?mode=edit")->assertStatus(200)->json('data');
        $this->assertEquals('079095111222', $unmasked['identity_card_number']);
        $this->assertEquals('0912345678', $unmasked['phone']);

        // Tài khoản bệnh nhân khác truy cập trực tiếp -> HTTP 403 trên tất cả thao tác
        Sanctum::actingAs($otherUser);
        $this->getJson("/api/patient-profiles/{$profileId}")->assertStatus(403);
        $this->getJson("/api/patient-profiles/{$profileId}?mode=edit")->assertStatus(403);
        $this->putJson("/api/patient-profiles/{$profileId}", ['full_name' => 'Bị sửa trái phép'])->assertStatus(403);
        $this->postJson("/api/patient-profiles/{$profileId}/revoke-consent")->assertStatus(403);

        // Bác sĩ có ca khám của hồ sơ: xem được HTTP 200 nhưng KỂ CẢ có ?mode=edit vẫn bị che dữ liệu
        $specialty = Specialty::factory()->create();
        $assignedDoctor = Doctor::factory()->create(['specialty_id' => $specialty->id]);
        $unrelatedDoctor = Doctor::factory()->create(['specialty_id' => $specialty->id]);
        $slot = Slot::factory()->create(['owner_id' => $assignedDoctor->id, 'specialty_id' => $specialty->id]);

        Booking::factory()->create([
            'user_id' => $owner->id,
            'patient_profile_id' => $profileId,
            'slot_id' => $slot->id,
            'doctor_id' => $assignedDoctor->id,
            'status' => BookingStatus::CONFIRMED,
        ]);

        Sanctum::actingAs(User::findOrFail($assignedDoctor->user_id));
        $doctorView = $this->getJson("/api/patient-profiles/{$profileId}?mode=edit")->assertStatus(200)->json('data');
        $this->assertNotEquals('079095111222', $doctorView['identity_card_number']);
        $this->assertNotEquals('0912345678', $doctorView['phone']);

        // Bác sĩ không có ca khám với hồ sơ -> HTTP 403
        Sanctum::actingAs(User::findOrFail($unrelatedDoctor->user_id));
        $this->getJson("/api/patient-profiles/{$profileId}")->assertStatus(403);
    }
}
