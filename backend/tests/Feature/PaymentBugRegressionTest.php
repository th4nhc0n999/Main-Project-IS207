<?php

namespace Tests\Feature;

use App\Jobs\ProcessBookingExpiriesJob;
use App\Models\Booking;
use App\Models\Doctor;
use App\Models\ExamType;
use App\Models\PatientProfile;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Slot;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BookingStateMachine;
use App\Services\PaymentGatewayService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentBugRegressionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(9, 0));
        config(['payment.demo_gateway.enabled' => true, 'payment.momo.enabled' => false,
            'medsi.qr_secret' => str_repeat('payment-regression-', 3)]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function booking(): Booking
    {
        $patient = User::factory()->create();
        $profile = PatientProfile::factory()->create(['user_id' => $patient->id]);
        $doctor = Doctor::factory()->create();
        $slot = Slot::factory()->create(['owner_id' => $doctor->id, 'specialty_id' => $doctor->specialty_id,
            'work_date' => today()->addDays(2), 'start_time' => '09:00:00', 'end_time' => '09:30:00', 'booked_count' => 1, 'capacity' => 1, 'status' => 'full']);
        $booking = Booking::factory()->create(['user_id' => $patient->id, 'patient_profile_id' => $profile->id,
            'doctor_id' => $doctor->id, 'slot_id' => $slot->id, 'status' => 'pending_payment', 'hold_expires_at' => now()->addMinutes(15)]);
        Payment::factory()->create(['booking_id' => $booking->id]);
        Sanctum::actingAs($patient);

        return $booking;
    }

    private function momo(): void
    {
        config(['payment.demo_gateway.enabled' => false,
            'payment.momo.partner_code' => 'TEST_PARTNER', 'payment.momo.access_key' => 'test-access', 'payment.momo.secret_key' => 'test-secret',
            'payment.momo.ipn_url' => 'https://backend.example.test/api/payments/momo/ipn',
            'payment.momo.redirect_url' => 'https://frontend.example.test/payment']);
    }

    private function start(Booking $booking, string $method = 'qr_pay'): object
    {
        $row = app(PaymentGatewayService::class)->start($booking->id, $method, $booking->user);
        if (str_starts_with($row->transaction_code, 'MOMO-')) {
            $meta = json_decode($row->raw_payload, true);
            $meta['partner_code'] = config('payment.momo.partner_code');
            $meta['create_attempted_at'] = now()->toIso8601String();
            DB::table('payment_transactions')->where('id', $row->id)->update(['raw_payload' => json_encode($meta)]);
        }

        return $row;
    }

    private function job(): array
    {
        return app(ProcessBookingExpiriesJob::class)->handle(app(BookingStateMachine::class), app(AuditLogger::class));
    }

    private function momoResponse($request, int $code, int $receipt = 0): array
    {
        return ['partnerCode' => 'TEST_PARTNER', 'orderId' => $request['orderId'], 'requestId' => $request['requestId'],
            'amount' => $request['amount'] ?? 220000, 'resultCode' => $code, 'transId' => $receipt,
            'responseTime' => now()->getTimestampMs(), 'payUrl' => 'https://test-payment.momo.vn/v2/gateway/pay?test=1'];
    }

    public function test_03_verified_late_success_recovers_failed_simulation_once(): void
    {
        $booking = $this->booking();
        $tx = $this->start($booking);
        $gateway = app(PaymentGatewayService::class);
        $gateway->cancelSimulation($tx->transaction_code, $booking->user);
        $this->travelTo(now()->addMinutes(21));
        $this->job();
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/payments/simulate', ['transaction_code' => $tx->transaction_code, 'status' => 'success'])->assertOk();
        }
        $this->assertSame('expired', $booking->fresh()->status->value);
        $this->assertSame(220000, (int) $booking->payment->fresh()->received_amount);
        $this->assertSame(1, Refund::where('payment_id', $booking->payment->id)->where('policy_case', 'late_payment')->count());
        $this->assertSame(220000, (int) Refund::where('payment_id', $booking->payment->id)->sum('amount'));
        $gateway->callback($booking->id, $tx->transaction_code, 220000, 'failed');
        $this->assertSame(220000, (int) $booking->payment->fresh()->received_amount);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'PAYMENT_RESULT_CONFLICT')->where('entity_id', $tx->id)->count());
    }

    public function test_01_counter_entries_are_retired_but_historical_method_remains_readable(): void
    {
        $booking = $this->booking();
        $booking->payment->update(['method' => 'store_pay']);
        $this->getJson('/api/me/bookings/'.$booking->id)->assertOk()->assertJsonPath('data.payment.method', 'store_pay');
        $this->postJson('/api/payments/bookings/'.$booking->id.'/store-pay')->assertNotFound();
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/bookings/'.$booking->id.'/confirm-store-pay')->assertNotFound();
        $this->assertSame(0, (int) $booking->payment->fresh()->received_amount);
    }

    public function test_02_adult_phone_is_optional_but_bad_phone_and_missing_guardian_are_rejected(): void
    {
        $this->booking();
        $fields = [
            'full_name' => 'Adult payment fixture',
            'dob' => '1990-01-01',
            'gender' => 'other',
            'province' => 'Thành phố Hồ Chí Minh',
            'district' => 'Quận 1',
            'ward' => 'Phường Bến Nghé',
            'ethnicity' => 'Kinh',
            'relationship' => 'Bản thân',
            'consent_agreed' => true,
        ];
        $cccdExtra = ['identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH', 'identity_card_expiry_date' => '2035-01-01'];
        $this->postJson('/api/patient-profiles', $fields + $cccdExtra + ['identity_card_number' => '079090123456', 'phone' => null])->assertCreated();
        $this->postJson('/api/patient-profiles', $fields + $cccdExtra + ['identity_card_number' => '079090123457', 'phone' => 'bad-number'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $fields['dob'] = '2020-01-01';
        $this->postJson('/api/patient-profiles', $fields)->assertUnprocessable()->assertJsonValidationErrors(['guardian_name', 'guardian_phone', 'guardian_relationship']);
    }

    public function test_03_signed_ipn_recovers_a_failed_order_and_flags_a_changed_receipt(): void
    {
        $booking = $this->booking();
        $this->momo();
        $tx = $this->start($booking, 'momo');
        app(PaymentGatewayService::class)->callback($booking->id, $tx->transaction_code, 220000, 'failed');
        $this->travelTo(now()->addMinutes(21));
        $this->job();
        $data = ['partnerCode' => 'TEST_PARTNER', 'orderId' => $tx->transaction_code, 'requestId' => $tx->transaction_code,
            'amount' => 220000, 'resultCode' => 0, 'transId' => 923123, 'responseTime' => now()->getTimestampMs(),
            'orderInfo' => 'MEDSI fixture', 'orderType' => 'momo_wallet', 'message' => 'OK', 'payType' => 'qr', 'extraData' => ''];
        $sign = function ($body) {
            $parts = ['accessKey=test-access'];
            foreach (['amount', 'extraData', 'message', 'orderId', 'orderInfo', 'orderType', 'partnerCode', 'payType', 'requestId', 'responseTime', 'resultCode', 'transId'] as $key) {
                $parts[] = $key.'='.$body[$key];
            }

            return hash_hmac('sha256', implode('&', $parts), 'test-secret');
        };
        $this->postJson('/api/payments/momo/ipn', $data + ['signature' => str_repeat('0', 64)])->assertForbidden();
        $this->assertSame(0, (int) $booking->payment->fresh()->received_amount);
        $data['signature'] = $sign($data);
        $this->postJson('/api/payments/momo/ipn', $data)->assertNoContent();
        $this->postJson('/api/payments/momo/ipn', $data)->assertNoContent();
        $data['transId'] = 923124;
        $data['signature'] = $sign($data);
        $this->postJson('/api/payments/momo/ipn', $data)->assertNoContent();
        $this->assertSame(220000, (int) $booking->payment->fresh()->received_amount);
        $this->assertSame('expired', $booking->fresh()->status->value);
        $this->assertSame(1, Refund::where('payment_id', $booking->payment->id)->count());
        $this->assertSame('needs_review', json_decode(DB::table('payment_transactions')->find($tx->id)->raw_payload, true)['reconciliation']['status']);
    }

    public function test_03_momo_failure_then_verified_receipt_is_recovered_after_expiry(): void
    {
        $booking = $this->booking();
        $this->momo();
        $tx = $this->start($booking, 'momo');
        $count = 0;
        Http::fake(function ($request) use (&$count) {
            $count++;

            return Http::response($this->momoResponse($request, $count === 1 ? 1006 : 0, $count === 1 ? 0 : 900123));
        });
        $this->postJson('/api/payments/momo/transactions/'.$tx->transaction_code.'/query')->assertOk()->assertJsonPath('data.status', 'failed');
        $this->travelTo(now()->addMinutes(21));
        $this->job();
        $this->postJson('/api/payments/momo/transactions/'.$tx->transaction_code.'/query')->assertOk()->assertJsonPath('data.status', 'success');
        $this->postJson('/api/payments/momo/transactions/'.$tx->transaction_code.'/query')->assertOk();
        $this->assertSame('expired', $booking->fresh()->status->value);
        $this->assertSame(220000, (int) $booking->payment->fresh()->received_amount);
        $this->assertSame(1, Refund::where('payment_id', $booking->payment->id)->count());
    }

    public function test_03_momo_claim_without_receipt_is_flagged_without_accounting_money(): void
    {
        $booking = $this->booking();
        $this->momo();
        $tx = $this->start($booking, 'momo');
        Http::fake(fn ($request) => Http::response($this->momoResponse($request, 0, 0)));
        $this->postJson('/api/payments/momo/transactions/'.$tx->transaction_code.'/query')->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertSame(0, (int) $booking->payment->fresh()->received_amount);
        $row = DB::table('payment_transactions')->find($tx->id);
        $this->assertSame('needs_review', json_decode($row->raw_payload, true)['reconciliation']['status']);
    }

    public function test_04_both_refund_simulation_apis_reject_production_when_disabled(): void
    {
        $booking = $this->booking();
        $booking->payment->update(['received_amount' => 220000, 'status' => 'paid']);
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);
        $refund = Refund::factory()->create(['payment_id' => $booking->payment->id, 'booking_id' => $booking->id,
            'amount' => 220000, 'exam_fee_refunded' => 200000, 'service_fee_refunded' => 20000, 'status' => 'approved', 'approved_by' => $admin->id]);
        config(['payment.demo_gateway.enabled' => false]);
        $this->app->instance('env', 'production');
        $this->postJson('/api/admin/refunds/'.$refund->id.'/process-simulation')->assertForbidden();
        $this->postJson('/api/payments/refunds/'.$refund->id.'/transition', ['status' => 'processing'])->assertForbidden();
        $this->assertSame('approved', $refund->fresh()->status->value);
        $this->assertSame(0, (int) $booking->payment->fresh()->refunded_amount);
        $this->app->instance('env', 'testing');
        config(['payment.demo_gateway.enabled' => true]);
        $this->postJson('/api/admin/refunds/'.$refund->id.'/process-simulation')->assertOk();
        $this->postJson('/api/admin/refunds/'.$refund->id.'/process-simulation')->assertOk();
        $this->assertSame(220000, (int) $booking->payment->fresh()->refunded_amount);
    }

    public function test_05_rejected_creation_allows_switch_without_extending_hold(): void
    {
        $booking = $this->booking();
        $this->momo();
        $hold = $booking->hold_expires_at->timestamp;
        Http::fake(fn ($request) => Http::response($this->momoResponse($request, 98)));
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'momo'])->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertSame(0, DB::table('payment_transactions')->where('payment_id', $booking->payment->id)->where('status', 'pending')->count());
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'qr_pay'])->assertOk();
        $this->assertSame($hold, $booking->fresh()->hold_expires_at->timestamp);
    }

    public function test_05_unknown_connection_outcome_keeps_same_pending_attempt(): void
    {
        $booking = $this->booking();
        $this->momo();
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('Synthetic timeout');
        });
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'momo'])->assertStatus(503);
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'qr_pay'])->assertUnprocessable();
        $this->assertSame(1, DB::table('payment_transactions')->where('payment_id', $booking->payment->id)->where('status', 'pending')->count());
        $this->assertSame(1, $calls);
    }

    public function test_06_repeated_refund_decision_keeps_original_reason_and_audit(): void
    {
        $booking = $this->booking();
        $booking->payment->update(['received_amount' => 220000, 'status' => 'paid']);
        $refund = Refund::factory()->create(['payment_id' => $booking->payment->id, 'booking_id' => $booking->id]);
        Sanctum::actingAs(User::factory()->admin()->create());
        foreach (['Ghi chú A', 'Ghi chú B'] as $reason) {
            $this->postJson('/api/admin/refunds/'.$refund->id.'/decide', ['decision' => 'approve', 'reason' => $reason])->assertOk();
        }
        $this->assertSame('Ghi chú A', $refund->fresh()->reason);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'AU-18')->where('entity_type', 'refund')->where('entity_id', $refund->id)->count());
    }

    public function test_07_return_url_uses_configured_allowed_local_port_not_attacker_origin(): void
    {
        $booking = $this->booking();
        $this->momo();
        $this->app->instance('env', 'local');
        config(['payment.momo.ipn_url' => null, 'payment.momo.redirect_url' => null,
            'payment.frontend_url' => 'http://127.0.0.1:35173', 'cors.allowed_origins' => ['http://127.0.0.1:35173']]);
        Http::fake(fn ($request) => Http::response($this->momoResponse($request, 0)));
        $this->withHeader('Origin', 'https://attacker.example.test')->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'momo'])->assertOk();
        Http::assertSent(fn ($request) => $request['redirectUrl'] === 'http://127.0.0.1:35173/payment?booking_id='.$booking->id.'&from=momo');
    }

    public function test_08_missing_refunds_are_404_and_invalid_transition_is_422(): void
    {
        $booking = $this->booking();
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/refunds/999999999/decide', ['decision' => 'approve', 'reason' => 'Không tồn tại'])->assertNotFound();
        $this->postJson('/api/admin/refunds/999999999/process-simulation')->assertNotFound();
        $refund = Refund::factory()->create(['payment_id' => $booking->payment->id, 'booking_id' => $booking->id]);
        $this->postJson('/api/admin/refunds/'.$refund->id.'/process-simulation')->assertUnprocessable();
    }

    public function test_10_pending_simulator_can_be_retired_after_demo_is_disabled(): void
    {
        $booking = $this->booking();
        $tx = $this->start($booking, 'momo');
        config(['payment.demo_gateway.enabled' => false]);
        $this->app->instance('env', 'production');
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'momo'])->assertOk()->assertJsonPath('data.provider', 'simulator')->assertJsonPath('data.simulation', false);
        $this->postJson('/api/payments/simulate', ['transaction_code' => $tx->transaction_code, 'status' => 'success'])->assertForbidden();
        $this->postJson('/api/payments/transactions/'.$tx->transaction_code.'/cancel-simulation')->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertSame(0, (int) $booking->payment->fresh()->received_amount);
        Http::assertNothingSent();
        $this->app->instance('env', 'testing');
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'qr_pay'])->assertOk();
    }

    public function test_10_pending_sandbox_keeps_checkout_and_query_after_demo_is_enabled(): void
    {
        $booking = $this->booking();
        $this->momo();
        Http::fake(fn ($request) => Http::response($this->momoResponse($request, 0, str_ends_with($request->url(), '/query') ? 812345 : 0)));
        $created = $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'momo'])->assertOk();
        $code = $created->json('data.transaction_code');
        config(['payment.demo_gateway.enabled' => true]);
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'momo'])->assertOk()->assertJsonPath('data.simulation', false)->assertJsonPath('data.checkout.payUrl', $created->json('data.checkout.payUrl'));
        Http::assertSentCount(1);
        $this->postJson('/api/payments/simulate', ['transaction_code' => $code, 'status' => 'success'])->assertForbidden();
        $this->postJson('/api/payments/momo/transactions/'.$code.'/query')->assertOk()->assertJsonPath('data.status', 'success');
        $this->assertSame(220000, (int) $booking->payment->fresh()->received_amount);
    }

    public function test_11_scheduler_reconciles_missing_ipn_and_refunds_late_money_once(): void
    {
        $booking = $this->booking();
        $this->momo();
        $tx = $this->start($booking, 'momo');
        $calls = 0;
        Http::fake(function ($request) use (&$calls) {
            $calls++;

            return Http::response($this->momoResponse($request, $calls === 1 ? 7000 : 0, $calls === 1 ? 0 : 991122));
        });
        $this->travelTo(now()->addMinutes(16));
        $this->assertSame(1, $this->job()['momo_queries']);
        $this->assertSame(0, $this->job()['momo_queries']);
        $this->travelTo(now()->addMinutes(5));
        $this->assertSame(1, $this->job()['momo_queries']);
        $this->job();
        Http::assertSentCount(2);
        $this->assertSame('expired', $booking->fresh()->status->value);
        $this->assertSame(220000, (int) $booking->payment->fresh()->received_amount);
        $this->assertSame(1, Refund::where('payment_id', $booking->payment->id)->count());
    }

    public function test_11_automatic_query_budget_stops_and_records_need_for_review(): void
    {
        $booking = $this->booking();
        $this->momo();
        $this->start($booking, 'momo');
        config(['payment.momo.reconcile.max_attempts' => 2]);
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('Synthetic network outage');
        });
        $this->travelTo(now()->addMinutes(16));
        $this->job();
        $this->job();
        $this->travelTo(now()->addMinute());
        $this->job();
        $this->travelTo(now()->addMinutes(5));
        $this->job();
        $this->assertSame(2, $calls);
        $this->assertSame(0, (int) $booking->payment->fresh()->received_amount);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'PAYMENT_RECONCILIATION_REQUIRED')->count());
    }

    public function test_12_cancel_after_boundary_returns_server_time_and_support_code(): void
    {
        $booking = $this->booking();
        $hospitalId = $booking->doctor->hospital_id;
        $exam = ExamType::factory()->create(['hospital_id' => $hospitalId]);
        $booking->update(['booking_type' => 'hospital', 'doctor_id' => null, 'hospital_id' => $hospitalId, 'exam_type_id' => $exam->id, 'status' => 'confirmed']);
        $booking->slot->update(['owner_type' => 'hospital', 'owner_id' => $booking->hospital_id, 'work_date' => today()->addDay()]);
        $this->travelTo(now()->setTime(9, 0, 1));
        $this->postJson('/api/hospital-bookings/'.$booking->id.'/cancel', ['reason' => 'Bận'])->assertUnprocessable()
            ->assertJsonPath('code', 'CANCELLATION_WINDOW_CLOSED')->assertJsonStructure(['server_time', 'cancellation_cutoff']);
        $this->assertSame('confirmed', $booking->fresh()->status->value);
    }

    public function test_13_web_demo_offers_momo_checkout_and_keeps_vietqr_in_the_simulator(): void
    {
        $this->momo();
        $this->app->instance('env', 'production');
        config(['payment.momo.enabled' => true, 'payment.demo_gateway.enabled' => true]);
        Http::fake(fn ($request) => Http::response($this->momoResponse($request, 0)
            + ($request['requestType'] === 'captureWallet' ? ['qrCodeUrl' => 'momo://test-qr'] : [])));

        foreach (['momo' => 'captureWallet', 'atm' => 'payWithATM', 'credit_card' => 'payWithCC'] as $method => $requestType) {
            $booking = $this->booking();
            $this->getJson('/api/me/bookings/'.$booking->id)->assertOk()->assertJsonPath('data.payment.can_choose_momo_simulation', true);
            $response = $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => $method])
                ->assertOk()->assertJsonPath('data.provider', 'momo_sandbox')->assertJsonPath('data.simulation', false)
                ->assertJsonPath('data.checkout.payUrl', 'https://test-payment.momo.vn/v2/gateway/pay?test=1');
            $code = $response->json('data.transaction_code');
            $this->assertStringStartsWith('MOMO-', $code);
            if ($method === 'momo') {
                $response->assertJsonPath('data.qr_format', 'momo_deeplink')->assertJsonStructure(['data' => ['qr_svg']]);
            }
            Http::assertSent(fn ($request) => $request['requestType'] === $requestType && $request['orderId'] === $code);
        }

        $booking = $this->booking();
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'qr_pay'])
            ->assertOk()->assertJsonPath('data.provider', 'simulator')->assertJsonPath('data.simulation', true)
            ->assertJsonPath('data.qr_format', 'vietqr')->assertJsonStructure(['data' => ['qr_svg']]);
        Http::assertSentCount(3);
    }

    public function test_13_momo_can_switch_to_a_separate_simulation_after_the_gateway_confirms_failure(): void
    {
        $this->momo();
        $this->app->instance('env', 'production');
        config(['payment.momo.enabled' => true, 'payment.demo_gateway.enabled' => true]);
        $booking = $this->booking();
        $start = ['booking_id' => $booking->id, 'method' => 'momo'];
        $queries = 0;
        Http::fake(function ($request) use (&$queries) {
            if (str_ends_with($request->url(), '/query')) {
                return Http::response($this->momoResponse($request, ++$queries === 1 ? 7000 : 1006));
            }

            return Http::response($this->momoResponse($request, 0));
        });
        $code = $this->postJson('/api/payments/start', $start)->assertOk()->json('data.transaction_code');
        $this->postJson('/api/payments/simulate', ['transaction_code' => $code, 'status' => 'success'])->assertForbidden();
        $this->postJson('/api/payments/start', $start + ['mode' => 'simulation'])->assertUnprocessable();
        $this->postJson('/api/payments/momo/transactions/'.$code.'/query')->assertOk()->assertJsonPath('data.status', 'pending');
        $this->postJson('/api/payments/start', $start + ['mode' => 'simulation'])->assertUnprocessable();
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/demo/bookings/'.$booking->id.'/simulate-payment', [])->assertUnprocessable();
        $this->assertSame(0, (int) $booking->payment->fresh()->received_amount);

        Sanctum::actingAs($booking->user);
        $this->postJson('/api/payments/momo/transactions/'.$code.'/query')->assertOk()->assertJsonPath('data.status', 'failed');
        $simulated = $this->postJson('/api/payments/start', $start + ['mode' => 'simulation'])->assertOk()
            ->assertJsonPath('data.provider', 'simulator')->assertJsonPath('data.simulation', true)
            ->json('data.transaction_code');
        $this->assertStringStartsWith('SIM-', $simulated);
        $this->postJson('/api/payments/simulate', ['transaction_code' => $simulated, 'status' => 'success'])->assertOk();
        $this->assertSame(220000, (int) $booking->payment->fresh()->received_amount);
        Http::assertSentCount(3);
    }

    public function test_13_web_checkout_and_simulation_require_their_own_flags(): void
    {
        $this->momo();
        $this->app->instance('env', 'production');
        $booking = $this->booking();
        foreach (['momo', 'atm', 'credit_card', 'qr_pay'] as $method) {
            $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => $method])->assertForbidden();
        }
        Http::assertNothingSent();

        config(['payment.momo.enabled' => true]);
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'momo', 'mode' => 'simulation'])->assertForbidden();
        $this->getJson('/api/me/bookings/'.$booking->id)->assertOk()->assertJsonPath('data.payment.can_choose_momo_simulation', false);
        Http::fake(fn ($request) => Http::response($this->momoResponse($request, 0)));
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'momo'])
            ->assertOk()->assertJsonPath('data.provider', 'momo_sandbox');
        Http::assertSentCount(1);
    }

    public function test_14_expired_checkout_without_amount_unlocks_retry_after_create_timeout(): void
    {
        $booking = $this->booking();
        $this->momo();
        $hold = $booking->hold_expires_at->timestamp;
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/create')) {
                throw new ConnectionException('Synthetic timeout');
            }

            $response = $this->momoResponse($request, 1005);
            unset($response['amount']);

            return Http::response($response);
        });
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'momo'])->assertStatus(503);
        $transaction = DB::table('payment_transactions')->where('payment_id', $booking->payment->id)->first();
        $this->assertSame('pending', $transaction->status);

        $this->postJson('/api/payments/momo/transactions/'.$transaction->transaction_code.'/query')
            ->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertSame(0, (int) $booking->payment->fresh()->received_amount);
        $this->postJson('/api/payments/start', ['booking_id' => $booking->id, 'method' => 'qr_pay'])
            ->assertOk()->assertJsonPath('data.provider', 'simulator')->assertJsonPath('data.status', 'pending');
        $this->assertSame($hold, $booking->fresh()->hold_expires_at->timestamp);
        $this->assertSame(2, DB::table('payment_transactions')->where('payment_id', $booking->payment->id)->count());
    }

    public function test_14_expiry_exception_still_requires_matching_identity_and_rejects_success_without_amount(): void
    {
        $booking = $this->booking();
        $this->momo();
        $transaction = $this->start($booking, 'momo');
        $overrides = [];
        Http::fake(function ($request) use (&$overrides) {
            $response = $this->momoResponse($request, 1005, 811122);
            unset($response['amount']);

            return Http::response(array_replace($response, $overrides));
        });

        foreach ([
            ['partnerCode' => 'OTHER_PARTNER'],
            ['orderId' => 'different-order'],
            ['requestId' => 'different-request'],
            ['amount' => 1000],
            ['resultCode' => 0],
            ['resultCode' => 9000],
            ['resultCode' => 1000],
        ] as $overrides) {
            $this->postJson('/api/payments/momo/transactions/'.$transaction->transaction_code.'/query')
                ->assertUnprocessable();
        }

        $this->assertSame('pending', DB::table('payment_transactions')->where('id', $transaction->id)->value('status'));
        $this->assertSame(0, (int) $booking->payment->fresh()->received_amount);
    }
}
