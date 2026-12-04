<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Doctor;
use App\Models\Slot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\SlotSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingDemoPreparationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(9, 0));
        config(['payment.demo_gateway.enabled' => true, 'medsi.qr_secret' => str_repeat('demo-fixture-', 4)]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public function test_preparation_produces_bookable_and_confirmed_today_without_duplicates(): void
    {
        $doctorUser = User::factory()->create(['role' => 'doctor']);
        $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id]);
        $patient = User::factory()->create();
        $arguments = ['--doctor' => $doctorUser->email, '--patient' => $patient->email];
        $this->artisan('medsi:prepare-booking-demo', $arguments)->assertSuccessful();
        $this->artisan('medsi:prepare-booking-demo', $arguments)->assertSuccessful();
        $bookings = Booking::where('user_id', $patient->id)->get();
        $this->assertCount(1, $bookings);
        $booking = $bookings->first();
        $this->assertSame(BookingStatus::CONFIRMED, $booking->status);
        $this->assertTrue($booking->slot->work_date->isToday());
        $this->assertNotNull($booking->ticket);
        $this->assertSame(1, $booking->slot->booked_count);
        $this->assertEquals((int) $doctor->consultation_fee + 20000, (int) $booking->payment->total_amount);
        $available = Slot::where('owner_type', 'doctor')->where('owner_id', $doctor->id)->where('status', 'available')->firstOrFail();
        $this->assertTrue(CarbonImmutable::parse($available->work_date->toDateString().' '.$available->start_time)->gte(now()->addMinutes(120)));
        $this->seed(SlotSeeder::class);
        $this->seed(SlotSeeder::class);
        $this->assertSame(1, $booking->slot->fresh()->booked_count);
        $this->assertSame('full', $booking->slot->fresh()->status);
        foreach (Doctor::all() as $item) {
            $this->assertTrue(Slot::where('owner_type', 'doctor')->where('owner_id', $item->id)->whereDate('work_date', '>', today())
                ->where('status', 'available')->where('capacity', 1)->where('booked_count', 0)->exists());
        }
    }

    public function test_preparation_is_disabled_when_demo_flag_is_off(): void
    {
        config(['payment.demo_gateway.enabled' => false]);
        $this->artisan('medsi:prepare-booking-demo')->assertFailed();
    }

    public function test_evening_preparation_does_not_create_a_slot_crossing_midnight(): void
    {
        $this->travelTo(now()->setTime(19, 0));
        $doctorUser = User::factory()->create(['role' => 'doctor']);
        $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id]);
        $patient = User::factory()->create();
        $this->artisan('medsi:prepare-booking-demo', ['--doctor' => $doctorUser->email, '--patient' => $patient->email])->assertSuccessful();
        $booking = Booking::where('user_id', $patient->id)->firstOrFail();
        $this->assertSame(BookingStatus::CONFIRMED, $booking->status);
        $this->assertTrue($booking->slot->work_date->isToday());
        foreach (Slot::where('owner_type', 'doctor')->where('owner_id', $doctor->id)->get() as $slot) {
            $this->assertLessThan($slot->end_time, $slot->start_time);
        }
    }
}
