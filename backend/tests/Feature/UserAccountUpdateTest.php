<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserAccountUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_users_can_update_their_own_account_info_without_exposing_phone_in_audit(): void
    {
        $this->putJson('/api/user', ['name' => 'No Auth'])->assertUnauthorized();

        $doctor = User::factory()->doctor()->create([
            'name' => 'BS. Cũ',
            'phone' => '0902000001',
        ]);
        Sanctum::actingAs($doctor);

        $this->putJson('/api/user', [
            'name' => 'BS. Đã Đổi Tên',
            'phone' => '12345',
        ])->assertUnprocessable()->assertJsonValidationErrors(['phone']);

        $response = $this->putJson('/api/user', [
            'name' => 'BS. Đã Đổi Tên',
            'phone' => '0912345678',
        ])->assertOk();

        $response->assertJsonPath('user.name', 'BS. Đã Đổi Tên')
            ->assertJsonPath('user.phone', '0912345678');

        $this->assertDatabaseHas('users', [
            'id' => $doctor->id,
            'name' => 'BS. Đã Đổi Tên',
            'phone' => '0912345678',
        ]);

        $audit = AuditLog::query()
            ->where('action', 'AU-20')
            ->where('entity_type', 'user')
            ->where('entity_id', $doctor->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertStringNotContainsString('0912345678', json_encode($audit->changes));
    }
}
