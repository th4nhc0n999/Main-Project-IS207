<?php

namespace Tests\Feature\E2E;

use App\Enums\BookingStatus;
use App\Models\AuditLog;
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

        // Hồ sơ 3: Chưa từng đặt lịch nào + có bản ghi consent
        $neverBookedProfile = PatientProfile::factory()->create(['user_id' => $user->id]);
        $consent = PatientConsent::factory()->create([
            'user_id' => $user->id,
            'patient_profile_id' => $neverBookedProfile->id,
            'is_agreed' => true,
        ]);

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
        // 2. Hồ sơ có lịch sử cũ -> Xóa mềm (Soft Delete)
        // =========================================================
        $response2 = $this->deleteJson("/api/patient-profiles/{$historyProfile->id}");

        $response2->assertStatus(200);

        $this->assertSoftDeleted('patient_profiles', [
            'id' => $historyProfile->id,
        ]);
        $this->deleteJson("/api/patient-profiles/{$historyProfile->id}")->assertNotFound();

        // Kiểm tra khôi phục hồ sơ đã xóa mềm (restore)
        $restoreResp = $this->postJson("/api/patient-profiles/{$historyProfile->id}/restore");
        $restoreResp->assertStatus(200);

        $this->assertDatabaseHas('patient_profiles', [
            'id' => $historyProfile->id,
            'deleted_at' => null,
        ]);

        $restoreAudit = AuditLog::query()
            ->where('action', 'AU-07')
            ->where('entity_type', 'patient_profile')
            ->where('entity_id', $historyProfile->id)
            ->firstOrFail();
        $this->assertEquals($user->id, $restoreAudit->actor_id);
        $this->assertEquals(['action_type' => 'restore'], $restoreAudit->changes);

        // =========================================================
        // 3. Hồ sơ chưa từng đặt lịch -> Xóa cứng (Hard Delete), giữ nguyên consent
        // =========================================================
        $response3 = $this->deleteJson("/api/patient-profiles/{$neverBookedProfile->id}");

        $response3->assertStatus(200);

        // Bản ghi bị xóa khỏi bảng patient_profiles
        $this->assertDatabaseMissing('patient_profiles', [
            'id' => $neverBookedProfile->id,
        ]);

        // Bằng chứng consent vẫn được bảo lưu đối soát
        $this->assertDatabaseHas('patient_consents', [
            'id' => $consent->id,
            'patient_profile_id' => $neverBookedProfile->id,
            'is_agreed' => true,
        ]);
        $this->deleteJson("/api/patient-profiles/{$neverBookedProfile->id}")->assertNotFound();

        $auditLogs = AuditLog::query()
            ->where('action', 'AU-08')
            ->where('entity_type', 'patient_profile')
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $auditLogs);

        foreach ([[$historyProfile, 'archive'], [$neverBookedProfile, 'delete']] as $index => [$profile, $action]) {
            $auditLog = $auditLogs[$index];
            $this->assertEquals($user->id, $auditLog->actor_id);
            $this->assertSame('user', $auditLog->actor_type);
            $this->assertEquals($profile->id, $auditLog->entity_id);
            $this->assertEquals(['profile_id' => $profile->id, 'action_type' => $action], $auditLog->changes);
        }
    }

    public function test_e17_confirmed_booking_blocks_deletion_and_cancelled_booking_soft_deletes(): void
    {
        $user = User::factory()->create(['role' => 'patient']);
        Sanctum::actingAs($user);

        $specialty = Specialty::factory()->create();
        $doctor = Doctor::factory()->create(['specialty_id' => $specialty->id]);
        $slot1 = Slot::factory()->create(['owner_id' => $doctor->id, 'specialty_id' => $specialty->id]);
        $slot2 = Slot::factory()->create(['owner_id' => $doctor->id, 'specialty_id' => $specialty->id]);
        $slot3 = Slot::factory()->create(['owner_id' => $doctor->id, 'specialty_id' => $specialty->id]);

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

        // Lịch checked_in (đã tiếp nhận tại quầy) -> xóa mềm để giữ lịch sử/snapshot
        $checkedInProfile = PatientProfile::factory()->create(['user_id' => $user->id]);
        Booking::factory()->create([
            'user_id' => $user->id,
            'patient_profile_id' => $checkedInProfile->id,
            'slot_id' => $slot3->id,
            'doctor_id' => $doctor->id,
            'status' => BookingStatus::CHECKED_IN,
        ]);

        $this->deleteJson("/api/patient-profiles/{$checkedInProfile->id}")
            ->assertStatus(200)
            ->assertJson(['action' => 'soft_deleted']);

        $this->assertSoftDeleted('patient_profiles', [
            'id' => $checkedInProfile->id,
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

    public function test_e17_archived_profile_listing_and_duplicate_cccd_returns_422_until_restored(): void
    {
        $user = User::factory()->create(['role' => 'patient']);
        $otherUser = User::factory()->create(['role' => 'patient']);

        $specialty = Specialty::factory()->create();
        $doctor = Doctor::factory()->create(['specialty_id' => $specialty->id]);
        $slot = Slot::factory()->create(['owner_id' => $doctor->id, 'specialty_id' => $specialty->id]);

        $archivedProfile = PatientProfile::factory()->create([
            'user_id' => $user->id,
            'identity_card_number' => '079091009999',
            'phone' => '0911009999',
        ]);
        Booking::factory()->create([
            'user_id' => $user->id,
            'patient_profile_id' => $archivedProfile->id,
            'slot_id' => $slot->id,
            'doctor_id' => $doctor->id,
            'status' => BookingStatus::CHECKED_IN,
        ]);

        $otherActiveProfile = PatientProfile::factory()->create([
            'user_id' => $user->id,
            'identity_card_number' => '079091008888',
        ]);

        Sanctum::actingAs($user);
        $this->deleteJson("/api/patient-profiles/{$archivedProfile->id}")
            ->assertOk()
            ->assertJson(['action' => 'soft_deleted']);

        // Danh sách thường không gồm hồ sơ đã lưu trữ
        $activeList = $this->getJson('/api/patient-profiles')->assertOk()->json('data');
        $this->assertFalse(collect($activeList)->contains('id', $archivedProfile->id));
        $this->assertTrue(collect($activeList)->contains('id', $otherActiveProfile->id));

        // Danh sách đã lưu trữ chỉ hiển thị cho chủ sở hữu và luôn che dữ liệu nhạy cảm kể cả khi mode=edit
        $trashed = $this->getJson('/api/patient-profiles?trashed=1')->assertOk();
        $trashed->assertJsonCount(1, 'data');
        $trashed->assertJsonPath('data.0.id', $archivedProfile->id);
        $this->assertNotNull($trashed->json('data.0.deleted_at'));
        $this->assertNotEquals('079091009999', $trashed->json('data.0.identity_card_number'));
        $this->assertNotEquals('0911009999', $trashed->json('data.0.phone'));

        $trashedEdit = $this->getJson('/api/patient-profiles?trashed=1&mode=edit')->assertOk();
        $this->assertNotEquals('079091009999', $trashedEdit->json('data.0.identity_card_number'));
        $this->assertNotEquals('0911009999', $trashedEdit->json('data.0.phone'));
        $trashedEdit->assertJsonMissingPath('data.0.identity_card_issue_place');

        // User khác không xem được hồ sơ đã lưu trữ
        Sanctum::actingAs($otherUser);
        $this->getJson('/api/patient-profiles?trashed=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Tạo mới hoặc cập nhật trùng CCCD hồ sơ đã lưu trữ đều trả 422 hướng dẫn khôi phục (không 500)
        Sanctum::actingAs($user);
        $options = $this->getJson('/api/profile-options?province='.urlencode('Tỉnh Đồng Nai').'&district='.urlencode('Thành phố Biên Hòa'))
            ->assertOk()
            ->json('data');

        $createDup = $this->postJson('/api/patient-profiles', [
            'full_name' => 'Tạo trùng CCCD lưu trữ',
            'dob' => '1991-03-18',
            'gender' => 'male',
            'relationship' => 'Khác',
            'province' => 'Tỉnh Đồng Nai',
            'district' => 'Thành phố Biên Hòa',
            'ward' => $options['wards'][0],
            'ethnicity' => 'Kinh',
            'identity_card_number' => '079091009999',
            'identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH',
            'identity_card_expiry_date' => now()->addYears(10)->format('Y-m-d'),
            'consent_agreed' => true,
        ]);
        $createDup->assertUnprocessable()->assertJsonValidationErrors(['identity_card_number']);
        $createMsg = implode(' ', $createDup->json('errors.identity_card_number'));
        $this->assertStringContainsString('lưu trữ', $createMsg);
        $this->assertStringContainsString('khôi phục', $createMsg);

        $updateDup = $this->putJson("/api/patient-profiles/{$otherActiveProfile->id}", [
            'identity_card_number' => '079091009999',
            'identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH',
            'identity_card_expiry_date' => now()->addYears(10)->format('Y-m-d'),
        ]);
        $updateDup->assertUnprocessable()->assertJsonValidationErrors(['identity_card_number']);
        $updateMsg = implode(' ', $updateDup->json('errors.identity_card_number'));
        $this->assertStringContainsString('lưu trữ', $updateMsg);
        $this->assertStringContainsString('khôi phục', $updateMsg);

        // Route restore chỉ nhận số nguyên
        $this->postJson('/api/patient-profiles/not-a-number/restore')->assertNotFound();

        // Khôi phục thành công -> quay lại danh sách đang dùng và biến mất khỏi danh sách lưu trữ
        $this->postJson("/api/patient-profiles/{$archivedProfile->id}/restore")->assertOk();

        $activeAfter = $this->getJson('/api/patient-profiles')->assertOk()->json('data');
        $restoredItem = collect($activeAfter)->firstWhere('id', $archivedProfile->id);
        $this->assertNotNull($restoredItem);
        $this->assertArrayNotHasKey('deleted_at', $restoredItem);

        $this->getJson('/api/patient-profiles?trashed=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
