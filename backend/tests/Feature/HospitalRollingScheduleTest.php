<?php

namespace Tests\Feature;

use App\Enums\BookingEvent;
use App\Models\Booking;
use App\Models\User;
use App\Services\BookingStateMachine;
use App\Services\HospitalSlotAvailabilityService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HospitalRollingScheduleTest extends TestCase
{
    private int $hospital;

    private int $specialty;

    private int $exam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(6, 0));
        config(['medsi.hospital_schedule.enabled' => true]);
        $this->hospital = $this->newHospital();
        $this->specialty = $this->newSpecialty();
        $this->exam = $this->newExam($this->hospital, $this->specialty);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        $this->travelBack();
        parent::tearDown();
    }

    public function test_api_fills_seven_days_including_weekends_and_generated_slot_can_be_booked(): void
    {
        $slots = $this->getJson('/api/hospitals/'.$this->hospital.'/slots?specialty_id='.$this->specialty)
            ->assertOk()->assertJsonCount(14, 'data')->json('data');
        $this->assertCount(7, array_unique(array_column($slots, 'work_date')));
        $this->assertSame('2026-12-06', $slots[0]['work_date']); // Sunday
        $this->assertSame('2026-12-12', $slots[13]['work_date']); // Saturday
        $this->assertSame(50, $slots[0]['remaining_capacity']);
        $this->assertSame(40, $slots[1]['remaining_capacity']);

        $patient = User::factory()->create(['role' => 'patient', 'status' => 'active']);
        $profile = DB::table('patient_profiles')->insertGetId(['user_id' => $patient->id,
            'full_name' => 'Test Patient', 'dob' => '1990-01-01', 'gender' => 'other', 'relationship' => 'self']);
        DB::table('patient_consents')->insert(['user_id' => $patient->id, 'patient_profile_id' => $profile,
            'policy_version' => 'test', 'is_agreed' => true, 'agreed_at' => now(), 'ip_address' => '127.0.0.1']);
        $booking = app(BookingStateMachine::class)->apply(new Booking([
            'user_id' => $patient->id, 'hospital_id' => $this->hospital, 'booking_type' => 'hospital',
            'exam_type_id' => $this->exam, 'slot_id' => $slots[0]['id'], 'patient_profile_id' => $profile,
            'request_key' => (string) Str::uuid(),
        ]), BookingEvent::T01, $patient);
        $this->assertSame('pending_payment', $booking->status->value);
        $this->getJson('/api/hospitals/'.$this->hospital.'/slots')->assertOk()
            ->assertJsonCount(14, 'data')->assertJsonPath('data.0.remaining_capacity', 49);
        $this->assertSame(0, app(HospitalSlotAvailabilityService::class)->ensure($this->hospital));
    }

    public function test_reruns_preserve_reservations_blocked_full_and_custom_overlapping_shifts(): void
    {
        $service = app(HospitalSlotAvailabilityService::class);
        $this->assertSame(14, $service->ensure($this->hospital));
        $query = $this->slots();
        $ids = $query->orderBy('work_date')->orderBy('start_time')->pluck('id');
        DB::table('slots')->where('id', $ids[0])->update(['booked_count' => 3]);
        DB::table('slots')->where('id', $ids[1])->update(['status' => 'blocked']);
        DB::table('slots')->where('id', $ids[2])->update(['status' => 'full', 'booked_count' => 2, 'capacity' => 2]);
        DB::table('slots')->where('id', $ids[3])->update(['start_time' => '12:00:00', 'end_time' => '17:00:00', 'capacity' => 9]);
        $before = $this->slots()->orderBy('id')->get()->toJson();
        $audits = DB::table('audit_logs')->where('entity_type', 'hospital')->where('entity_id', $this->hospital)->count();
        $this->assertSame(0, $service->ensure($this->hospital));
        $this->getJson('/api/hospitals/'.$this->hospital.'/slots')->assertOk()->assertJsonCount(12, 'data');
        $this->assertSame($before, $this->slots()->orderBy('id')->get()->toJson());
        $this->assertSame($audits, DB::table('audit_logs')->where('entity_type', 'hospital')->where('entity_id', $this->hospital)->count());
    }

    public function test_after_rollover_and_scheduler_downtime_seven_bookable_dates_are_restored(): void
    {
        $service = app(HospitalSlotAvailabilityService::class);
        $service->ensure($this->hospital);
        $this->travelTo(now()->addDays(4)->setTime(14, 0));
        $slots = $this->getJson('/api/hospitals/'.$this->hospital.'/slots')->assertOk()->json('data');
        $this->assertCount(14, $slots);
        $this->assertCount(7, array_unique(array_column($slots, 'work_date')));
        // Tomorrow's shifts are less than 24 hours away, so the first bookable day is +2.
        $this->assertSame('2026-12-11', $slots[0]['work_date']);
        $this->assertSame('2026-12-17', $slots[13]['work_date']);
        $this->assertSame(0, $service->ensure($this->hospital));
        $this->assertSame(0, $this->slots()->where('work_date', '2026-12-05')->count());
    }

    public function test_scheduler_fills_every_active_hospital_and_specialty_with_an_active_exam(): void
    {
        $otherHospital = $this->newHospital();
        $otherSpecialty = $this->newSpecialty();
        $this->newExam($this->hospital, $otherSpecialty);
        $this->newExam($otherHospital, $otherSpecialty);
        $deletedHospital = $this->newHospital();
        $this->newExam($deletedHospital, $this->specialty);
        DB::table('hospitals')->where('id', $deletedHospital)->update(['deleted_at' => now()]);
        $emptyHospital = $this->newHospital();
        $deletedExam = $this->newExam($emptyHospital, $this->specialty);
        DB::table('exam_types')->where('id', $deletedExam)->update(['deleted_at' => now()]);

        $this->artisan('medsi:ensure-hospital-slots')->assertSuccessful();
        $this->assertSame(28, $this->slots()->count());
        $this->assertSame(14, DB::table('slots')->where('owner_type', 'hospital')->where('owner_id', $otherHospital)->count());
        foreach ([$deletedHospital, $emptyHospital] as $id) {
            $this->assertSame(0, DB::table('slots')->where('owner_type', 'hospital')->where('owner_id', $id)->count());
        }
        $this->assertSame(0, DB::table('slots')->where('owner_type', 'doctor')->where('owner_id', $this->hospital)->count());
    }

    public function test_exact_24_hour_boundary_and_afternoon_cutoff_keep_seven_bookable_dates(): void
    {
        $this->travelTo(now()->setTime(13, 0));
        $slots = $this->getJson('/api/hospitals/'.$this->hospital.'/slots')->assertOk()->json('data');
        $this->assertCount(13, $slots);
        $this->assertCount(7, array_unique(array_column($slots, 'work_date')));
        $this->assertSame('2026-12-06', $slots[0]['work_date']);
        $this->assertSame('13:00:00', $slots[0]['start_time']);
        $this->travelTo(now()->addSecond());
        $slots = $this->getJson('/api/hospitals/'.$this->hospital.'/slots')->assertOk()->json('data');
        $this->assertCount(14, $slots);
        $this->assertCount(7, array_unique(array_column($slots, 'work_date')));
        $this->assertSame('2026-12-07', $slots[0]['work_date']);
        $this->assertSame('2026-12-13', $slots[13]['work_date']);
    }

    public function test_general_exam_gets_specialty_options_and_automation_can_be_disabled(): void
    {
        DB::table('exam_types')->where('id', $this->exam)->update(['specialty_id' => null]);
        Sanctum::actingAs(User::factory()->create(['role' => 'patient', 'status' => 'active']));
        $this->getJson('/api/hospitals/'.$this->hospital.'/booking-options')->assertOk()
            ->assertJsonFragment(['id' => $this->specialty]);
        $this->assertSame(14, $this->slots()->where('specialty_id', $this->specialty)->count());
        config(['medsi.hospital_schedule.enabled' => false]);
        $other = $this->newHospital();
        $this->newExam($other, $this->specialty);
        $this->getJson('/api/hospitals/'.$other.'/slots')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(0, app(HospitalSlotAvailabilityService::class)->ensure($other));
    }

    private function slots(): Builder
    {
        return DB::table('slots')->where('owner_type', 'hospital')->where('owner_id', $this->hospital);
    }

    private function newHospital(): int
    {
        return DB::table('hospitals')->insertGetId(['name' => 'Test rolling hospital', 'address' => 'Test', 'city' => 'Test']);
    }

    private function newSpecialty(): int
    {
        return DB::table('specialties')->insertGetId(['code' => 'T'.Str::random(8), 'name' => 'Test specialty', 'slug' => (string) Str::uuid()]);
    }

    private function newExam(int $hospital, int $specialty): int
    {
        return DB::table('exam_types')->insertGetId(['hospital_id' => $hospital, 'specialty_id' => $specialty, 'name' => 'Test exam', 'price' => 200000]);
    }
}
