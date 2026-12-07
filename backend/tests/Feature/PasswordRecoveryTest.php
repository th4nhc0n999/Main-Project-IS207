<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\Hospital;
use App\Models\User;
use App\Notifications\ResetAccountPassword;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        if (! Schema::hasTable('password_reset_tokens')) {
            $this->artisan('migrate', ['--path' => 'database/migrations/2026_12_07_000001_create_password_reset_tokens_table.php', '--force' => true])->assertSuccessful();
        }
        DB::beginTransaction();
        Notification::fake();
        config(['auth.frontend_url' => 'https://medsi.example.test', 'mail.default' => 'array']);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        $this->travelBack();
        parent::tearDown();
    }

    private function user(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['role' => 'patient', 'status' => 'active', 'password' => 'OldPassword123!']);
    }

    private function link(User $user): string
    {
        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk();

        return Notification::sent($user, ResetAccountPassword::class)->last()->token;
    }

    private function payload(User $user, string $token): array
    {
        return ['email' => $user->email, 'token' => $token, 'password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'];
    }

    public function test_known_unknown_and_disabled_emails_have_same_response_and_only_supported_user_gets_mail(): void
    {
        $user = $this->user();
        $disabled = $this->user(['status' => 'disabled']);
        $valid = $this->postJson('/api/auth/forgot-password', ['email' => strtoupper($user->email)])->assertOk()->json();
        foreach ([$disabled->email, 'missing@example.test'] as $email) {
            $this->assertSame($valid, $this->postJson('/api/auth/forgot-password', ['email' => $email])->assertOk()->json());
        }
        Notification::assertSentTo($user, ResetAccountPassword::class);
        Notification::assertNotSentTo($disabled, ResetAccountPassword::class);
        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk();
        Notification::assertSentToTimes($user, ResetAccountPassword::class, 1);
        $token = Notification::sent($user, ResetAccountPassword::class)->first()->token;
        $stored = DB::table('password_reset_tokens')->where('email', $user->email)->value('token');
        $this->assertNotSame($token, $stored);
        $this->assertTrue(Hash::check($token, $stored));
        $mail = Notification::sent($user, ResetAccountPassword::class)->first()->toMail($user);
        $this->assertStringStartsWith('https://medsi.example.test/reset-password#', $mail->actionUrl);
        $this->assertTrue(Hash::check('OldPassword123!', $user->fresh()->password));
    }

    public function test_reset_changes_password_revokes_all_tokens_and_is_single_use(): void
    {
        $user = $this->user();
        $oldToken = $user->createToken('old')->plainTextToken;
        $user->createToken('second');
        $token = $this->link($user);
        $this->postJson('/api/auth/reset-password', $this->payload($user, $token))->assertOk();
        $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->postJson('/api/auth/reset-password', $this->payload($user, $token))->assertStatus(422);
        $this->withToken($oldToken)->getJson('/api/auth/me')->assertUnauthorized();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'OldPassword123!'])->assertUnauthorized();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'NewPassword123!'])->assertOk();
        $audit = DB::table('audit_logs')->where('action', 'AU-05')->where('entity_id', $user->id)->get();
        $this->assertCount(1, $audit);
        $this->assertStringNotContainsString($token, $audit->toJson());
        $this->assertStringNotContainsString('NewPassword123!', $audit->toJson());
    }

    public function test_wrong_expired_and_replaced_links_cannot_change_password(): void
    {
        $user = $this->user();
        $first = $this->link($user);
        $this->postJson('/api/auth/reset-password', $this->payload($user, 'wrong'))->assertStatus(422);
        $this->travel(61)->minutes();
        $this->postJson('/api/auth/reset-password', $this->payload($user, $first))->assertStatus(422);
        $second = $this->link($user);
        $this->postJson('/api/auth/reset-password', $this->payload($user, $first))->assertStatus(422);
        $this->postJson('/api/auth/reset-password', $this->payload($user, $second))->assertOk();
    }

    public function test_token_is_bound_to_email_and_disabled_account_cannot_reset(): void
    {
        $user = $this->user();
        $other = $this->user();
        $token = $this->link($user);
        $this->postJson('/api/auth/reset-password', $this->payload($other, $token))->assertStatus(422);
        $user->update(['status' => 'disabled']);
        $this->postJson('/api/auth/reset-password', $this->payload($user, $token))->assertStatus(422);
        $this->assertTrue(Hash::check('OldPassword123!', $user->fresh()->password));
    }

    public function test_pending_and_locked_accounts_keep_their_restrictions(): void
    {
        $pending = $this->user(['role' => 'doctor', 'status' => 'pending']);
        $locked = $this->user(['status' => 'locked', 'locked_until' => now()->addMinutes(15), 'failed_login_count' => 5]);
        foreach ([$pending, $locked] as $user) {
            $this->postJson('/api/auth/reset-password', $this->payload($user, $this->link($user)))->assertOk();
        }
        $this->assertSame(UserStatus::PENDING, $pending->fresh()->status);
        $this->assertSame(UserStatus::LOCKED, $locked->fresh()->status);
        $this->assertSame(5, $locked->fresh()->failed_login_count);
        $this->postJson('/api/auth/login', ['email' => $pending->email, 'password' => 'NewPassword123!'])
            ->assertOk()->assertJsonPath('data.user.require_password_change', true);
        $this->postJson('/api/auth/login', ['email' => $locked->email, 'password' => 'NewPassword123!'])->assertForbidden();
    }

    public function test_audit_failure_rolls_back_password_revocation_and_token_consumption(): void
    {
        $user = $this->user();
        $user->createToken('old');
        $token = $this->link($user);
        $this->mock(AuditLogger::class)->shouldReceive('log')->once()->andThrow(new \RuntimeException('Synthetic audit outage'));
        $this->postJson('/api/auth/reset-password', $this->payload($user, $token))->assertStatus(500);
        $this->assertTrue(Hash::check('OldPassword123!', $user->fresh()->password));
        $this->assertSame(1, $user->tokens()->count());
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_validation_and_ip_rate_limits(): void
    {
        $this->postJson('/api/auth/forgot-password', ['email' => 'invalid'])->assertStatus(422);
        $user = $this->user();
        $token = $this->link($user);
        $this->postJson('/api/auth/reset-password', [...$this->payload($user, $token), 'password_confirmation' => 'different'])->assertStatus(422);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/auth/forgot-password', ['email' => 'missing@example.test'])->assertOk();
        }
        $this->postJson('/api/auth/forgot-password', ['email' => 'missing@example.test'])->assertStatus(429);
    }

    public function test_admin_and_staff_can_reset_without_changing_role_or_hospital_scope(): void
    {
        $hospital = Hospital::factory()->create();
        foreach ([['role' => 'admin'], ['role' => 'staff', 'hospital_id' => $hospital->id]] as $attributes) {
            $user = $this->user($attributes);
            $this->postJson('/api/auth/reset-password', $this->payload($user, $this->link($user)))->assertOk();
            $this->assertSame($attributes['role'], $user->fresh()->role);
            $this->assertSame($attributes['hospital_id'] ?? null, $user->fresh()->hospital_id);
        }
    }

    public function test_production_log_mailer_is_rejected_for_both_existing_and_unknown_accounts(): void
    {
        $user = $this->user();
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        foreach ([$user->email, 'missing@example.test'] as $email) {
            $this->postJson('/api/auth/forgot-password', ['email' => $email])->assertStatus(503);
        }
        Notification::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }
}
