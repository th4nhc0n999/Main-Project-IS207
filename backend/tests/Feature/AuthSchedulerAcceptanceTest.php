<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Jobs\ProcessBookingExpiriesJob;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Doctor;
use App\Models\PatientProfile;
use App\Models\Payment;
use App\Models\Slot;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BookingStateMachine;
use App\Services\RefundService;
use App\Services\TicketQrService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthSchedulerAcceptanceTest extends TestCase
{
    private bool $started = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->started = true;
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(9, 0));
        config(['medsi.qr_secret' => str_repeat('acceptance-test-', 3)]);
    }

    protected function tearDown(): void
    {
        if ($this->started) {
            DB::rollBack();
        }
        $this->travelBack();
        parent::tearDown();
    }

    private function booking(string $status = 'pending_payment'): Booking
    {
        $patient = User::factory()->create();
        $doctor = Doctor::factory()->create();
        $profile = PatientProfile::factory()->create(['user_id' => $patient->id]);
        $slot = Slot::factory()->create(['owner_id' => $doctor->id, 'specialty_id' => $doctor->specialty_id,
            'work_date' => today(), 'start_time' => '09:00:00', 'end_time' => '09:30:00', 'booked_count' => 1]);
        $booking = Booking::factory()->create(['user_id' => $patient->id, 'patient_profile_id' => $profile->id,
            'doctor_id' => $doctor->id, 'slot_id' => $slot->id, 'status' => $status,
            'hold_expires_at' => now()->addMinutes(15), 'approval_expires_at' => now()->addMinutes(30)]);
        Payment::factory()->create(['booking_id' => $booking->id]);

        return $booking;
    }

    private function runJob(): array
    {
        return app(ProcessBookingExpiriesJob::class)->handle(app(BookingStateMachine::class), app(AuditLogger::class));
    }

    public function test_e03_hold_grace_boundary_and_repeat_are_idempotent(): void
    {
        $booking = $this->booking();
        $payment = Payment::where('booking_id', $booking->id)->firstOrFail();
        DB::table('payment_transactions')->insert(['payment_id' => $payment->id, 'transaction_code' => 'grace-test',
            'amount' => 220000, 'status' => 'pending', 'source' => 'gateway', 'received_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->travel(15)->minutes();
        $this->assertSame(0, $this->runJob()['expired_holds']);
        $this->travel(5)->minutes();
        $this->assertSame(1, $this->runJob()['expired_holds']);
        $this->assertSame(0, $this->runJob()['expired_holds']);
        $this->assertSame('expired', $booking->refresh()->status->value);
        $this->assertSame(0, $booking->slot->booked_count);
        $this->assertSame(1, AuditLog::where('action', 'AU-13')->where('entity_id', $booking->id)->count());
        $this->assertSame(0, DB::table('refunds')->where('booking_id', $booking->id)->count());
    }

    public function test_e03_hold_without_pending_expires_at_fifteen_minutes(): void
    {
        $booking = $this->booking();
        $this->travel(15)->minutes();
        $this->assertSame(1, $this->runJob()['expired_holds']);
        $this->assertSame(0, $booking->slot->booked_count);
    }

    public function test_e06_expiry_creates_one_full_refund_and_one_audit(): void
    {
        $booking = $this->booking('pending_approval');
        Payment::where('booking_id', $booking->id)->update(['status' => 'paid', 'received_amount' => 220000]);
        $this->travel(30)->minutes();
        $this->assertSame(1, $this->runJob()['expired_approvals']);
        $this->assertSame(0, $this->runJob()['expired_approvals']);
        $this->assertSame(0, $booking->slot->booked_count);
        $refunds = DB::table('refunds')->where('booking_id', $booking->id)->get();
        $this->assertCount(1, $refunds);
        $this->assertSame(220000, (int) $refunds[0]->amount);
        $this->assertSame(1, AuditLog::where('action', 'AU-13')->where('entity_id', $booking->id)->count());
        $approved = app(RefundService::class)->transition($refunds[0]->id, 'approved', User::factory()->admin()->create());
        $this->assertSame('approved', $approved->status);
    }

    public function test_audit_failure_rolls_back_expiry_slot_and_refund(): void
    {
        $booking = $this->booking('pending_approval');
        Payment::where('booking_id', $booking->id)->update(['status' => 'paid', 'received_amount' => 220000]);
        $this->travel(30)->minutes();
        $this->mock(AuditLogger::class)->shouldReceive('log')->andThrow(new \RuntimeException('audit unavailable'));
        $this->assertSame(0, $this->runJob()['expired_approvals']);
        $this->assertSame('pending_approval', $booking->refresh()->status->value);
        $this->assertSame(1, $booking->slot->booked_count);
        $this->assertSame(0, DB::table('refunds')->where('booking_id', $booking->id)->count());
    }

    public function test_e16_lock_revokes_tokens_and_unlocks_after_fifteen_minutes(): void
    {
        $user = User::factory()->create();
        $user->createToken('old-session');
        $payload = ['email' => $user->email, 'password' => 'incorrect'];
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', $payload)->assertUnauthorized();
        }
        $this->assertSame(UserStatus::LOCKED, $user->refresh()->status);
        $this->assertSame(0, $user->tokens()->count());
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertForbidden()->assertJsonPath('remaining_minutes', 15);
        $this->travel(15)->minutes();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password123'])->assertOk();
        $this->assertSame(UserStatus::ACTIVE, $user->refresh()->status);
    }

    public function test_failed_attempts_outside_window_do_not_accumulate(): void
    {
        $user = User::factory()->create();
        $payload = ['email' => $user->email, 'password' => 'incorrect'];
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/auth/login', $payload)->assertUnauthorized();
        }
        // Array cache follows real time; clear expired bucket explicitly as a cache expiry would.
        RateLimiter::clear('login_rate:'.md5($user->email));
        $this->travel(61)->seconds();
        $this->postJson('/api/auth/login', $payload)->assertUnauthorized();
        $this->assertSame(UserStatus::ACTIVE, $user->refresh()->status);
        $this->assertSame(1, $user->failed_login_count);
    }

    public function test_pending_doctor_stays_pending_after_lock_and_must_change_password(): void
    {
        $user = User::factory()->doctor()->create(['status' => 'pending']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnauthorized();
        }
        $this->travel(15)->minutes();
        $login = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertOk()->assertJsonPath('user.require_password_change', true);
        $this->withToken($login->json('token'))->getJson('/api/doctor/appointments')->assertForbidden();
        $this->withToken($login->json('token'))->postJson('/api/auth/first-login-change-password', [
            'current_password' => 'password123', 'new_password' => 'new-password123', 'new_password_confirmation' => 'new-password123',
        ])->assertOk();
        $this->assertSame(UserStatus::ACTIVE, $user->refresh()->status);
    }

    public function test_no_show_only_marks_eligibility_once_then_admin_confirms_with_reason(): void
    {
        $booking = $this->booking('confirmed');
        Ticket::factory()->create(['booking_id' => $booking->id]);
        $this->travel(15)->minutes();
        $this->assertSame(1, $this->runJob()['no_show_eligible']);
        $this->assertSame(0, $this->runJob()['no_show_eligible']);
        $this->assertSame('confirmed', $booking->refresh()->status->value);
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/bookings/'.$booking->id.'/no-show', [])->assertUnprocessable();
        $this->postJson('/api/admin/bookings/'.$booking->id.'/no-show', ['reason' => 'Đã kiểm tra tại cơ sở'])->assertOk();
        $this->assertSame('no_show', $booking->refresh()->status->value);
        $this->assertSame(1, $booking->slot->booked_count);
        $this->assertSame('expired', Ticket::where('booking_id', $booking->id)->first()->status->value);
    }

    public function test_staff_checkin_enforces_hospital_and_changes_state(): void
    {
        $booking = $this->booking('confirmed');
        $doctor = Doctor::findOrFail($booking->doctor_id);
        $ticket = Ticket::factory()->create(['booking_id' => $booking->id]);
        $token = app(TicketQrService::class)->sign($ticket->ticket_code, today()->toDateString());
        $ticket->update(['qr_token' => $token]);
        Sanctum::actingAs(User::factory()->staff()->create());
        $this->postJson('/api/staff/bookings/'.$booking->id.'/check-in', ['qr_token' => $token])->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => 'staff', 'hospital_id' => $doctor->hospital_id]));
        $this->postJson('/api/staff/bookings/'.$booking->id.'/check-in', ['qr_token' => $token])->assertOk();
        $this->assertSame('checked_in', $booking->refresh()->status->value);
        $this->assertSame(1, AuditLog::where('action', 'AU-14')->where('entity_id', $booking->id)->count());
    }

    public function test_admin_late_cancellation_uses_half_exam_refund_and_records_reason(): void
    {
        $booking = $this->booking('pending_approval');
        Payment::where('booking_id', $booking->id)->update(['status' => 'paid', 'received_amount' => 220000]);
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/bookings/'.$booking->id.'/cancel', ['reason' => 'Bệnh nhân yêu cầu hỗ trợ'])->assertOk();
        $this->assertSame(100000, (int) DB::table('refunds')->where('booking_id', $booking->id)->value('amount'));
        $this->assertSame(1, AuditLog::where('action', 'AU-11')->where('entity_id', $booking->id)->count());
    }

    public function test_admin_creates_pending_doctor_and_cannot_link_twice(): void
    {
        $doctor = Doctor::factory()->create(['user_id' => null]);
        Sanctum::actingAs(User::factory()->admin()->create());
        $payload = ['doctor_id' => $doctor->id, 'name' => 'Doctor', 'email' => 'new-doctor@example.test', 'password' => 'temporary-password'];
        $response = $this->postJson('/api/admin/doctors/account', $payload)->assertCreated();
        $id = $response->json('doctor.user_id');
        $this->assertSame(UserStatus::PENDING, User::findOrFail($id)->status);
        $this->assertSame($id, $doctor->refresh()->user_id);
        $payload['email'] = 'another@example.test';
        $this->postJson('/api/admin/doctors/account', $payload)->assertUnprocessable();
        $this->assertSame(1, AuditLog::where('action', 'AU-20')->where('entity_id', $id)->count());
    }

    public function test_patient_and_doctor_cannot_read_other_users_bookings_or_admin(): void
    {
        $booking = $this->booking();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/patient/bookings/'.$booking->id)->assertForbidden();
        Sanctum::actingAs(User::factory()->doctor()->create());
        $this->getJson('/api/doctor/bookings/'.$booking->id)->assertForbidden();
        $this->getJson('/api/admin/bookings')->assertForbidden();
        Sanctum::actingAs(User::findOrFail(Doctor::findOrFail($booking->doctor_id)->user_id));
        $this->getJson('/api/doctor/bookings/'.$booking->id)->assertOk();
    }

    public function test_manual_checkin_and_completion_require_and_audit_reason(): void
    {
        $booking = $this->booking('confirmed');
        Ticket::factory()->create(['booking_id' => $booking->id]);
        Sanctum::actingAs(User::factory()->admin()->create());
        $url = '/api/admin/bookings/'.$booking->id;
        $this->postJson($url.'/check-in', [])->assertUnprocessable();
        $this->postJson($url.'/check-in', ['reason' => 'Manual reception'])->assertOk();
        $this->postJson($url.'/complete', [])->assertUnprocessable();
        $this->postJson($url.'/complete', ['reason' => 'Visit finished'])->assertOk();
        $this->assertSame('completed', $booking->refresh()->status->value);
        $this->assertSame('Visit finished', AuditLog::where('action', 'AU-15')->where('entity_id', $booking->id)->value('reason'));
    }

    public function test_hospital_no_show_uses_end_plus_two_hours(): void
    {
        $booking = $this->booking('confirmed');
        $hospital = Doctor::findOrFail($booking->doctor_id)->hospital_id;
        $exam = DB::table('exam_types')->insertGetId(['hospital_id' => $hospital, 'specialty_id' => $booking->slot->specialty_id,
            'name' => 'Exam', 'price' => 200000, 'created_at' => now(), 'updated_at' => now()]);
        $booking->update(['booking_type' => 'hospital', 'hospital_id' => $hospital, 'exam_type_id' => $exam, 'doctor_id' => null]);
        $booking->slot->update(['owner_type' => 'hospital', 'owner_id' => $hospital]);
        Ticket::factory()->create(['booking_id' => $booking->id]);
        $this->travel(149)->minutes();
        $this->assertSame(0, $this->runJob()['no_show_eligible']);
        $this->travel(1)->minutes();
        $this->assertSame(1, $this->runJob()['no_show_eligible']);
        $this->assertSame('confirmed', $booking->refresh()->status->value);
    }

    public function test_audit_masks_nested_objects_and_reason_and_rejects_bulk_mutations(): void
    {
        $id = app(AuditLogger::class)->log('AU-07', 'patient_profile', null, 'system', [
            'nested' => (object) ['qrToken' => 'secret-qr', 'CCCD' => '012345678901', 'password' => 'secret'],
        ], 'CCCD 012345678901');
        $log = AuditLog::findOrFail($id);
        $this->assertStringNotContainsString('012345678901', json_encode($log->toArray()));
        $this->assertSame('***MASKED***', $log->changes['nested']['qrToken']);
        $this->expectException(\LogicException::class);
        AuditLog::whereKey($id)->update(['reason' => 'overwrite']);
    }

    public function test_logout_revokes_current_token_and_audits_its_id(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('logout-test');
        $id = $token->accessToken->id;
        $this->withToken($token->plainTextToken)->postJson('/api/auth/logout')->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $log = AuditLog::where('action', 'AU-04')->where('entity_id', $user->id)->firstOrFail();
        $this->assertSame($id, $log->changes['token_id']);
    }
}
