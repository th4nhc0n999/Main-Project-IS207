<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\PatientProfile;
use App\Models\Payment;
use App\Models\Slot;
use App\Models\Specialty;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminStaffAndCancellationVisibilityTest extends TestCase
{
    private bool $started = false;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        $this->started = true;
        config(['medsi.qr_secret' => str_repeat('staff-cancel-test-', 3)]);
    }

    protected function tearDown(): void
    {
        if ($this->started) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_admin_can_create_and_list_pending_staff_account_scoped_to_hospital(): void
    {
        $admin = User::factory()->admin()->create();
        $hospital = Hospital::factory()->create();

        // Non-admin cannot access staff provisioning
        $patient = User::factory()->create();
        Sanctum::actingAs($patient);
        $this->getJson('/api/admin/staff')->assertForbidden();
        $this->postJson('/api/admin/staff/account', [
            'hospital_id' => $hospital->id,
            'name' => 'Nhan Vien A',
            'email' => 'staff-forbidden@example.test',
            'password' => 'SecretPass123!',
        ])->assertForbidden();

        // Admin creates staff account
        Sanctum::actingAs($admin);
        $res = $this->postJson('/api/admin/staff/account', [
            'hospital_id' => $hospital->id,
            'name' => 'Lê Thị Tiếp Nhận',
            'email' => 'staff.tiepnhan@example.test',
            'phone' => '0901234567',
            'password' => 'TempStaff123!',
        ])->assertCreated();

        $staffId = $res->json('staff.id');
        $staffUser = User::findOrFail($staffId);
        $this->assertSame('staff', $staffUser->role);
        $this->assertSame(UserStatus::PENDING, $staffUser->status);
        $this->assertSame($hospital->id, $staffUser->hospital_id);
        $this->assertSame(1, AuditLog::where('action', 'AU-20')->where('entity_id', $staffId)->count());

        // Duplicate email rejected
        $this->postJson('/api/admin/staff/account', [
            'hospital_id' => $hospital->id,
            'name' => 'Duplicate',
            'email' => 'staff.tiepnhan@example.test',
            'password' => 'TempStaff123!',
        ])->assertUnprocessable();

        // List endpoint returns created staff with hospital
        $list = $this->getJson('/api/admin/staff')->assertOk();
        $createdRow = collect($list->json('data'))->firstWhere('id', $staffId);
        $this->assertNotNull($createdRow);
        $this->assertSame($hospital->id, $createdRow['hospital_id']);
        $this->assertSame($hospital->name, $createdRow['hospital']['name']);
    }

    public function test_admin_slots_enforce_outpatient_hours_between_06_00_and_21_00(): void
    {
        $admin = User::factory()->admin()->create();
        $specialty = Specialty::factory()->create(['code' => 'CK91', 'slug' => 'spec-test-91']);
        $doctor = Doctor::factory()->create(['specialty_id' => $specialty->id]);
        $hospital = Hospital::factory()->create();
        $futureDate = today()->addDays(3)->format('Y-m-d');

        Sanctum::actingAs($admin);

        // Before 06:00 -> rejected
        $this->postJson('/api/admin/slots', [
            'owner_type' => 'doctor',
            'owner_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'work_date' => $futureDate,
            'start_time' => '05:30',
            'end_time' => '06:00',
            'capacity' => 1,
        ])->assertUnprocessable();

        // End after 21:00 -> rejected
        $this->postJson('/api/admin/slots', [
            'owner_type' => 'doctor',
            'owner_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'work_date' => $futureDate,
            'start_time' => '20:45',
            'end_time' => '21:15',
            'capacity' => 1,
        ])->assertUnprocessable();

        // Boundary 06:00-06:30 for doctor -> accepted
        $this->postJson('/api/admin/slots', [
            'owner_type' => 'doctor',
            'owner_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'work_date' => $futureDate,
            'start_time' => '06:00',
            'end_time' => '06:30',
            'capacity' => 1,
        ])->assertCreated();

        // Boundary up to 21:00 for hospital -> accepted
        $this->postJson('/api/admin/slots', [
            'owner_type' => 'hospital',
            'owner_id' => $hospital->id,
            'specialty_id' => $specialty->id,
            'work_date' => $futureDate,
            'start_time' => '18:00',
            'end_time' => '21:00',
            'capacity' => 15,
        ])->assertCreated();
    }

    public function test_two_way_cancellation_reason_visibility_for_admin_and_patient(): void
    {
        $admin = User::factory()->admin()->create();
        $patient = User::factory()->create();
        $profile = PatientProfile::factory()->create(['user_id' => $patient->id]);
        DB::table('patient_consents')->insert([
            'user_id' => $patient->id,
            'patient_profile_id' => $profile->id,
            'policy_version' => 'v1',
            'is_agreed' => true,
            'agreed_at' => now(),
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $specialty = Specialty::factory()->create(['code' => 'CK92', 'slug' => 'spec-test-92']);
        $hospital = Hospital::factory()->create();
        $examType = \App\Models\ExamType::create([
            'hospital_id' => $hospital->id,
            'specialty_id' => $specialty->id,
            'name' => 'Khám chuyên khoa Test',
            'price' => 200000,
        ]);

        $slotFarId = DB::table('slots')->insertGetId([
            'owner_type' => 'hospital',
            'owner_id' => $hospital->id,
            'specialty_id' => $specialty->id,
            'work_date' => today()->addDays(5)->format('Y-m-d'),
            'start_time' => '08:00:00',
            'end_time' => '11:30:00',
            'capacity' => 20,
            'booked_count' => 1,
            'status' => 'available',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $patientBooking = Booking::factory()->confirmed()->create([
            'user_id' => $patient->id,
            'patient_profile_id' => $profile->id,
            'booking_type' => 'hospital',
            'doctor_id' => null,
            'hospital_id' => $hospital->id,
            'exam_type_id' => $examType->id,
            'slot_id' => $slotFarId,
        ]);
        Payment::create([
            'booking_id' => $patientBooking->id,
            'method' => 'qr_pay',
            'exam_fee' => 200000,
            'discount_amount' => 0,
            'service_fee' => 20000,
            'total_amount' => 220000,
            'received_amount' => 220000,
            'refunded_amount' => 0,
            'status' => 'paid',
            'paid_at' => now(),
        ]);
        Ticket::factory()->create(['booking_id' => $patientBooking->id]);

        // 1. Patient cancels booking with reason -> Admin list returns cancel_reason and cancelled_by_user
        Sanctum::actingAs($patient);
        $this->postJson('/api/hospital-bookings/'.$patientBooking->id.'/cancel', [
            'reason' => 'Bệnh nhân bận công tác đột xuất',
        ])->assertOk();

        Sanctum::actingAs($admin);
        $adminList = $this->getJson('/api/admin/bookings')->assertOk();
        $adminRow = collect($adminList->json('data'))->firstWhere('id', $patientBooking->id);
        $this->assertNotNull($adminRow);
        $this->assertSame(BookingStatus::CANCELLED->value, $adminRow['status']);
        $this->assertSame('Bệnh nhân bận công tác đột xuất', $adminRow['cancel_reason']);
        $this->assertSame('patient', $adminRow['cancelled_by_user']['role']);

        // 2. Admin cancels another booking -> Patient history returns it in notices & ticket shows cancel_reason
        $slotSoonId = DB::table('slots')->insertGetId([
            'owner_type' => 'hospital',
            'owner_id' => $hospital->id,
            'specialty_id' => $specialty->id,
            'work_date' => today()->addDays(4)->format('Y-m-d'),
            'start_time' => '13:30:00',
            'end_time' => '16:30:00',
            'capacity' => 20,
            'booked_count' => 1,
            'status' => 'available',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $adminCancelledBooking = Booking::factory()->confirmed()->create([
            'user_id' => $patient->id,
            'patient_profile_id' => $profile->id,
            'booking_type' => 'hospital',
            'doctor_id' => null,
            'hospital_id' => $hospital->id,
            'exam_type_id' => $examType->id,
            'slot_id' => $slotSoonId,
        ]);
        Payment::create([
            'booking_id' => $adminCancelledBooking->id,
            'method' => 'qr_pay',
            'exam_fee' => 200000,
            'discount_amount' => 0,
            'service_fee' => 20000,
            'total_amount' => 220000,
            'received_amount' => 220000,
            'refunded_amount' => 0,
            'status' => 'paid',
            'paid_at' => now(),
        ]);
        Ticket::factory()->create(['booking_id' => $adminCancelledBooking->id]);

        $this->postJson('/api/admin/bookings/'.$adminCancelledBooking->id.'/cancel', [
            'reason' => 'Phòng khám bảo trì thiết bị khẩn cấp',
        ])->assertOk();

        Sanctum::actingAs($patient);
        $historyRes = $this->getJson('/api/bookings?tab=upcoming')->assertOk();
        $notice = collect($historyRes->json('notices'))->firstWhere('id', $adminCancelledBooking->id);
        $this->assertNotNull($notice);
        $this->assertSame('admin', $notice['cancelled_by_role']);
        $this->assertSame('Phòng khám bảo trì thiết bị khẩn cấp', $notice['cancel_reason']);

        if (extension_loaded('gd')) {
            $ticketRes = $this->getJson('/api/bookings/'.$adminCancelledBooking->id.'/ticket')->assertOk();
            $ticketData = $ticketRes->json('data');
        } else {
            $ticketData = app(\App\Services\BookingReadService::class)->detail($patient, $adminCancelledBooking->id);
        }

        $this->assertSame('cancelled', $ticketData['status']);
        $this->assertSame('admin', $ticketData['cancelled_by_role']);
        $this->assertSame('Phòng khám bảo trì thiết bị khẩn cấp', $ticketData['cancel_reason']);
    }
}
