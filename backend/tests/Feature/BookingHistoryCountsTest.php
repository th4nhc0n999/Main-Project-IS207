<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\PatientProfile;
use App\Models\Slot;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingHistoryCountsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_history_counts_do_not_mix_payment_and_approval_or_other_accounts(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $patient = User::factory()->create();
        $profile = PatientProfile::factory()->create(['user_id' => $patient->id]);
        foreach (['pending_payment', 'pending_approval'] as $status) {
            $slot = Slot::factory()->create();
            Booking::factory()->create(['user_id' => $patient->id, 'patient_profile_id' => $profile->id, 'doctor_id' => $slot->owner_id, 'slot_id' => $slot->id, 'status' => $status]);
        }
        Booking::factory()->create(['status' => 'pending_approval']);
        Sanctum::actingAs($patient);
        $this->getJson('/api/me/bookings?tab=upcoming&status=pending_approval&per_page=1')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'pending_approval')
            ->assertJsonPath('counts.pending_payment', 1)->assertJsonPath('counts.pending_approval', 1);
    }
}
