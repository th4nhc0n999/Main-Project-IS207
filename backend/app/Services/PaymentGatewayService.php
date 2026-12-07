<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\BookingEvent;
use App\Models\Booking;
use App\Models\Slot;
use App\Models\User;
use App\Support\SimulationAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentGatewayService
{
    public function __construct(private BookingStateMachine $machine) {}

    public function start(int $bookingId, string $method, User $user, bool $simulate = false): object
    {
        return DB::transaction(function () use ($bookingId, $method, $user, $simulate) {
            [$booking, $payment] = $this->lock($bookingId);
            $this->authorize($booking, $user);
            if (! in_array($method, ['atm', 'credit_card', 'qr_pay', 'momo'], true)) {
                $this->invalid('Phương thức thanh toán không hợp lệ.');
            }
            if ($booking->status->value !== 'pending_payment' || (int) $payment->received_amount > 0
                || ! $booking->hold_expires_at || now()->gte($booking->hold_expires_at)) {
                $this->invalid('Lịch không còn được phép bắt đầu thanh toán.');
            }
            $pending = DB::table('payment_transactions')->where('payment_id', $payment->id)
                ->where('status', 'pending')->first();
            if ($pending) {
                if ($simulate) {
                    SimulationAccess::ensureAllowed();
                }
                if ($payment->method !== $method || ($simulate && MomoSandboxService::isMomo($pending))) {
                    $this->invalid('Cần truy vấn giao dịch đang chờ trước khi đổi phương thức.');
                }

                $pending->hold_expires_at = $booking->hold_expires_at->toIso8601String();
                $pending->booking_code = $booking->code;

                return $pending;
            }
            if ($payment->method === 'store_pay') {
                $this->invalid('Không đổi giao dịch tại quầy sang trực tuyến.');
            }
            $momo = ! $simulate && MomoSandboxService::shouldUseSandbox($method);
            if ($momo) {
                app(MomoSandboxService::class)->assertConfigured();
                if ((int) $payment->total_amount < 1000 || (int) $payment->total_amount > ($method === 'credit_card' ? 10000000 : 50000000)) {
                    $this->invalid('Số tiền ngoài hạn mức của phương thức MoMo.');
                }
            } else {
                SimulationAccess::ensureAllowed();
            }
            DB::table('payments')->where('id', $payment->id)->update([
                'method' => $method, 'status' => 'pending', 'updated_at' => now(),
            ]);
            $id = DB::table('payment_transactions')->insertGetId([
                'payment_id' => $payment->id, 'transaction_code' => ($momo ? 'MOMO-' : 'SIM-').Str::uuid(),
                'amount' => $payment->total_amount, 'status' => 'pending',
                'source' => 'gateway',
                'raw_payload' => json_encode(['provider' => $momo ? 'momo_sandbox' : 'simulator', 'method' => $method,
                    ...($momo ? ['request_type' => MomoSandboxService::METHODS[$method]] : [])]),
                'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            $transaction = DB::table('payment_transactions')->find($id);
            $transaction->hold_expires_at = $booking->hold_expires_at->toIso8601String();
            $transaction->booking_code = $booking->code;

            return $transaction;
        });
    }

    /** Only a verified simulated gateway or authorized Admin may call this method. */
    public function callback(int $bookingId, string $code, int $amount, string $status, string $source = 'gateway', ?User $actor = null): object
    {
        return DB::transaction(function () use ($bookingId, $code, $amount, $status, $source, $actor) {
            [$booking, $payment] = $this->lock($bookingId);
            if (! in_array($status, ['success', 'failed'], true) || $amount !== (int) $payment->total_amount
                || ! in_array($source, ['gateway', 'demo_admin'], true)) {
                $this->invalid('Kết quả hoặc số tiền không khớp giao dịch.');
            }
            if ($payment->method === 'store_pay') {
                $this->invalid('Nguồn xác nhận không khớp phương thức thanh toán.');
            }
            $transaction = DB::table('payment_transactions')->where('transaction_code', $code)->lockForUpdate()->first();
            if ($transaction && ((int) $transaction->payment_id !== (int) $payment->id
                || (int) $transaction->amount !== $amount || $transaction->source !== $source)) {
                $this->invalid('Mã giao dịch đã thuộc một khoản thanh toán khác.');
            }
            if ($transaction && ($transaction->status === 'success' || ($transaction->status === 'failed' && $status === 'failed'))) {
                if ($transaction->status === 'success' && $status === 'failed') {
                    $this->recordConflict($transaction, ['incoming_status' => $status]);
                }
                // A confirmed receipt is never reversed by an error/cancellation. A
                // verified late receipt may, however, supersede a previous failure.
                $this->machine->apply($booking, BookingEvent::T15, 'gateway', ['transaction_code' => $code]);

                return $transaction;
            }
            $deadline = $booking->hold_expires_at?->copy();
            if ($deadline && $transaction
                && CarbonImmutable::parse($transaction->created_at)->lt($deadline)) {
                $deadline->addMinutes((int) config('medsi.grace_minutes'));
            }
            $withinHold = $deadline && now()->lt($deadline);
            $values = ['status' => $status, 'received_at' => now(), 'updated_at' => now()];
            if ($transaction && $transaction->status === 'failed' && $status === 'success') {
                $meta = json_decode($transaction->raw_payload ?? '{}', true) ?: [];
                $meta['verified_recovery'] = ['previous_status' => 'failed', 'confirmed_at' => now()->toIso8601String()];
                $values['raw_payload'] = json_encode($meta, JSON_THROW_ON_ERROR);
            }
            if ($transaction) {
                DB::table('payment_transactions')->where('id', $transaction->id)->update($values);
                $id = $transaction->id;
            } else {
                $id = DB::table('payment_transactions')->insertGetId($values + [
                    'payment_id' => $payment->id, 'transaction_code' => $code, 'amount' => $amount,
                    'source' => $source, 'created_at' => now(),
                ]);
            }
            app(AuditLogger::class)->log(AuditEvent::AU_17, 'payment_transaction', $id,
                $actor ?? 'gateway', [
                    'event' => 'payment_transaction.'.$status, 'from' => $transaction?->status, 'to' => $status,
                    'transaction_code' => $code, 'amount' => $amount, 'source' => $source,
                ]);
            if ($status === 'failed') {
                if ($booking->status->value === 'pending_payment' && (int) $payment->received_amount === 0) {
                    DB::table('payments')->where('id', $payment->id)->update(['status' => 'failed', 'updated_at' => now()]);
                    $this->machine->apply($booking, BookingEvent::T14, 'gateway', ['transaction_code' => $code]);
                }

                return DB::table('payment_transactions')->find($id);
            }
            $duplicate = (int) $payment->received_amount > 0;
            if ((int) $payment->received_amount > 999999999999 - $amount) {
                $this->invalid('Tổng tiền vượt giới hạn lưu trữ, cần đối soát.');
            }
            DB::table('payments')->where('id', $payment->id)->update([
                'received_amount' => (int) $payment->received_amount + $amount,
                'status' => 'paid', 'paid_at' => $payment->paid_at ?? now(), 'updated_at' => now(),
            ]);
            if (! $duplicate && $booking->status->value === 'pending_payment' && $withinHold) {
                $this->machine->apply($booking,
                    $booking->booking_type === 'doctor' ? BookingEvent::T02 : BookingEvent::T02H,
                    'gateway', ['transaction_code' => $code]);
            } else {
                if ($booking->status->value === 'pending_payment') {
                    $this->machine->apply($booking, BookingEvent::T03, 'system');
                    $booking->refresh();
                }
                $this->machine->apply($booking, BookingEvent::T16, 'gateway', ['transaction_code' => $code]);
            }

            return DB::table('payment_transactions')->find($id);
        });
    }

    public function flagConflict(int $bookingId, string $code, array $details): object
    {
        return DB::transaction(function () use ($bookingId, $code, $details) {
            [, $payment] = $this->lock($bookingId);
            $transaction = DB::table('payment_transactions')->where('payment_id', $payment->id)->where('transaction_code', $code)->lockForUpdate()->first();
            abort_unless($transaction, 404);
            $this->recordConflict($transaction, $details);

            return DB::table('payment_transactions')->find($transaction->id);
        });
    }

    public function cancelSimulation(string $code, User $actor): object
    {
        $transaction = DB::table('payment_transactions')->where('transaction_code', $code)->first();
        abort_unless($transaction && $transaction->source === 'gateway' && str_starts_with($code, 'SIM-'), 404);
        $payment = DB::table('payments')->find($transaction->payment_id);

        return DB::transaction(function () use ($code, $actor, $payment) {
            [$booking] = $this->lock($payment->booking_id);
            $this->authorize($booking, $actor);
            $current = DB::table('payment_transactions')->where('transaction_code', $code)->lockForUpdate()->first();
            if ($current->status !== 'pending') {
                return $current;
            }

            return $this->callback($booking->id, $code, (int) $current->amount, 'failed');
        });
    }

    private function recordConflict(object $transaction, array $details): void
    {
        $details = array_intersect_key($details, array_flip(['incoming_status', 'resultCode', 'transId']));
        $fingerprint = hash('sha256', json_encode($details, JSON_THROW_ON_ERROR));
        $meta = json_decode($transaction->raw_payload ?? '{}', true) ?: [];
        if (($meta['reconciliation']['fingerprint'] ?? '') === $fingerprint) {
            return;
        }
        $meta['reconciliation'] = ['status' => 'needs_review', 'fingerprint' => $fingerprint,
            'details' => $details, 'detected_at' => now()->toIso8601String()];
        DB::table('payment_transactions')->where('id', $transaction->id)->update(['raw_payload' => json_encode($meta, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        app(AuditLogger::class)->log('PAYMENT_RESULT_CONFLICT', 'payment_transaction', $transaction->id, 'gateway',
            ['transaction_code' => $transaction->transaction_code, 'recorded_status' => $transaction->status, ...$details]);
    }

    private function lock(int $bookingId): array
    {
        $reference = Booking::query()->findOrFail($bookingId);
        // Same lock order as BookingStateMachine to avoid cross-module deadlocks.
        Slot::query()->whereKey($reference->slot_id)->lockForUpdate()->firstOrFail();
        $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
        $payment = DB::table('payments')->where('booking_id', $bookingId)->lockForUpdate()->first();
        abort_unless($payment, 404);

        return [$booking, $payment];
    }

    private function authorize(Booking $booking, User $user): void
    {
        abort_unless($user->status->value === 'active' && ($user->role === 'admin'
            || ($user->role === 'patient' && (int) $booking->user_id === (int) $user->id)), 403);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['payment' => $message]);
    }
}
