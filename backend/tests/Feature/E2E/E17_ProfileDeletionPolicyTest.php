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
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class E17_ProfileDeletionPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_e17_profile_deletion_policy_three_scenarios_and_restore(): void
    {
        // Setup: Patient account
        $user = User::factory()->create(['role' => 'patient']);
        Sanctum::actingAs($user);

        $specialty = Specialty::factory()->create();
        $doctor = Doctor::factory()->create(['specialty_id' => $specialty->id]);
        $slot1 = Slot::factory()->create(['owner_id' => $doctor->id, 'specialty_id' => $specialty->id]);
        $slot2 = Slot::factory()->create(['owner_id' => $doctor->id, 'specialty_id' => $specialty->id]);

        // Hồ sơ 1: Có lịch khám đang chờ duyệt (pending_approval)
        $pendingProfile = PatientProfile::factory()->create(['user_id' => $user->id]);
        Booking::factory()->create([
            'user_id' => $user->id,
            'patient_profile_id' => $pendingProfile->id,
            'slot_id' => $slot1->id,
            'doctor_id' => $doctor->id,
            'status' => BookingStatus::PENDING_APPROVAL,
        ]);

        // Hồ sơ 2: Có lịch sử khám cũ đã hoàn tất (completed)
        $historyProfile = PatientProfile::factory()->create(['user_id' => $user->id]);
        Booking::factory()->create([
            'user_id' => $user->id,
            'patient_profile_id' => $historyProfile->id,
            'slot_id' => $slot2->id,
            'doctor_id' => $doctor->id,
            'status' => BookingStatus::COMPLETED,
        ]);

        // Hồ sơ 3: Chưa từng đặt lịch nào (tạo qua API để có đủ patient_consents và audit_logs)
        $createNeverResp = $this->postJson('/api/patient-profiles', [
            'full_name' => 'Hồ sơ chưa đặt lịch',
            'dob' => '1998-03-25',
            'gender' => 'male',
            'relationship' => 'Khác',
            'consent_agreed' => true,
        ])->assertStatus(201);

        $neverBookedId = $createNeverResp->json('data.id');
        $consent = PatientConsent::where('patient_profile_id', $neverBookedId)->firstOrFail();

        // =========================================================
        // 1. Hồ sơ có lịch chờ -> Chặn xóa với mã lỗi EX-PRF-06
        // =========================================================
        $response1 = $this->deleteJson("/api/patient-profiles/{$pendingProfile->id}");

        $response1->assertStatus(400)
            ->assertJson([
                'success' => false,
                'error_code' => 'EX-PRF-06',
            ]);

        $this->assertDatabaseHas('patient_profiles', [
            'id' => $pendingProfile->id,
            'deleted_at' => null,
        ]);

        // =========================================================
        // 2. Hồ sơ có lịch sử cũ -> Xóa mềm (Soft Delete) + ghi audit AU-08
        // =========================================================
        $response2 = $this->deleteJson("/api/patient-profiles/{$historyProfile->id}");

        $response2->assertStatus(200)
            ->assertJson(['action' => 'soft_deleted']);

        $this->assertSoftDeleted('patient_profiles', [
            'id' => $historyProfile->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'AU-08',
            'entity_type' => 'patient_profile',
            'entity_id' => $historyProfile->id,
            'actor_id' => $user->id,
        ]);

        // Kiểm tra khôi phục hồ sơ đã xóa mềm (restore) + ghi audit AU-07
        $restoreResp = $this->postJson("/api/patient-profiles/{$historyProfile->id}/restore");
        $restoreResp->assertStatus(200);

        $this->assertDatabaseHas('patient_profiles', [
            'id' => $historyProfile->id,
            'deleted_at' => null,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'AU-07',
            'entity_type' => 'patient_profile',
            'entity_id' => $historyProfile->id,
            'actor_id' => $user->id,
        ]);

        // =========================================================
        // 3. Hồ sơ chưa từng đặt lịch -> Xóa cứng (Hard Delete), giữ nguyên consent & audit_logs
        // =========================================================
        $response3 = $this->deleteJson("/api/patient-profiles/{$neverBookedId}");

        $response3->assertStatus(200)
            ->assertJson(['action' => 'hard_deleted']);

        // Bản ghi bị xóa khỏi bảng patient_profiles
        $this->assertDatabaseMissing('patient_profiles', [
            'id' => $neverBookedId,
        ]);

        // Bằng chứng consent và audit_logs vẫn được bảo lưu đầy đủ để đối soát
        $this->assertDatabaseHas('patient_consents', [
            'id' => $consent->id,
            'patient_profile_id' => $neverBookedId,
            'is_agreed' => true,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'AU-06',
            'entity_type' => 'patient_profile',
            'entity_id' => $neverBookedId,
            'actor_id' => $user->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'AU-09',
            'entity_type' => 'patient_consent',
            'entity_id' => $consent->id,
            'actor_id' => $user->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'AU-08',
            'entity_type' => 'patient_profile',
            'entity_id' => $neverBookedId,
            'actor_id' => $user->id,
        ]);
    }

    public function test_e17_confirmed_booking_blocks_deletion_and_cancelled_booking_soft_deletes(): void
    {
        $user = User::factory()->create(['role' => 'patient']);
        Sanctum::actingAs($user);

        $specialty = Specialty::factory()->create();
        $doctor = Doctor::factory()->create(['specialty_id' => $specialty->id]);
        $slot1 = Slot::factory()->create(['owner_id' => $doctor->id, 'specialty_id' => $specialty->id]);
        $slot2 = Slot::factory()->create(['owner_id' => $doctor->id, 'specialty_id' => $specialty->id]);

        // Lịch confirmed đang chờ khám -> chặn xóa EX-PRF-06
        $confirmedProfile = PatientProfile::factory()->create(['user_id' => $user->id]);
        Booking::factory()->create([
            'user_id' => $user->id,
            'patient_profile_id' => $confirmedProfile->id,
            'slot_id' => $slot1->id,
            'doctor_id' => $doctor->id,
            'status' => BookingStatus::CONFIRMED,
        ]);

        $this->deleteJson("/api/patient-profiles/{$confirmedProfile->id}")
            ->assertStatus(400)
            ->assertJson(['success' => false, 'error_code' => 'EX-PRF-06']);

        $this->assertDatabaseHas('patient_profiles', [
            'id' => $confirmedProfile->id,
            'deleted_at' => null,
        ]);

        // Lịch cancelled (đã có lịch sử nhưng không còn chờ) -> xóa mềm
        $cancelledProfile = PatientProfile::factory()->create(['user_id' => $user->id]);
        Booking::factory()->create([
            'user_id' => $user->id,
            'patient_profile_id' => $cancelledProfile->id,
            'slot_id' => $slot2->id,
            'doctor_id' => $doctor->id,
            'status' => BookingStatus::CANCELLED,
        ]);

        $this->deleteJson("/api/patient-profiles/{$cancelledProfile->id}")
            ->assertStatus(200)
            ->assertJson(['action' => 'soft_deleted']);

        $this->assertSoftDeleted('patient_profiles', [
            'id' => $cancelledProfile->id,
        ]);
    }

    public function test_e17_authorization_other_user_cannot_delete_or_restore_profile(): void
    {
        $owner = User::factory()->create(['role' => 'patient']);
        $otherUser = User::factory()->create(['role' => 'patient']);

        $specialty = Specialty::factory()->create();
        $doctor = Doctor::factory()->create(['specialty_id' => $specialty->id]);
        $slot = Slot::factory()->create(['owner_id' => $doctor->id, 'specialty_id' => $specialty->id]);

        $historyProfile = PatientProfile::factory()->create(['user_id' => $owner->id]);
        Booking::factory()->create([
            'user_id' => $owner->id,
            'patient_profile_id' => $historyProfile->id,
            'slot_id' => $slot->id,
            'doctor_id' => $doctor->id,
            'status' => BookingStatus::COMPLETED,
        ]);

        // User B không thể xóa hồ sơ của User A
        Sanctum::actingAs($otherUser);
        $this->deleteJson("/api/patient-profiles/{$historyProfile->id}")->assertStatus(403);
        $this->assertDatabaseHas('patient_profiles', [
            'id' => $historyProfile->id,
            'deleted_at' => null,
        ]);

        // User A xóa mềm hồ sơ, User B không thể khôi phục hộ
        Sanctum::actingAs($owner);
        $this->deleteJson("/api/patient-profiles/{$historyProfile->id}")->assertStatus(200);
        $this->assertSoftDeleted('patient_profiles', ['id' => $historyProfile->id]);

        Sanctum::actingAs($otherUser);
        $this->postJson("/api/patient-profiles/{$historyProfile->id}/restore")->assertStatus(404);
        $this->assertSoftDeleted('patient_profiles', ['id' => $historyProfile->id]);
    }
}
