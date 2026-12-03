<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\BookingEvent;
use App\Models\Booking;
use App\Models\Slot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StorePayService
{
    public function select(int $id, User $actor): Booking
    {
        return $this->locked($id, function ($booking, $slot, $payment) use ($actor) {
            abort_unless($actor->role === 'admin' || ($actor->role === 'patient' && (int) $booking->user_id === (int) $actor->id), 403);
            if ($booking->booking_type !== 'hospital' || $booking->status->value !== 'pending_payment'
                || (int) $payment->received_amount > 0 || ! $booking->hold_expires_at || now()->gte($booking->hold_expires_at)
                || DB::table('payment_transactions')->where('payment_id', $payment->id)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['booking' => 'Không thể chọn thanh toán tại cơ sở cho lịch này.']);
            }
            $deadline = CarbonImmutable::parse($slot->work_date->toDateString().' '.$slot->start_time)
                ->subMinutes((int) config('medsi.store_pay_cutoff_minutes_before', 30));
            if (now()->gte($deadline)) {
                throw ValidationException::withMessages(['booking' => 'Đã hết hạn thanh toán tại cơ sở.']);
            }
            DB::table('payments')->where('id', $payment->id)->update(['method' => 'store_pay', 'updated_at' => now()]);
            $booking->hold_expires_at = $deadline;
            $booking->save();
            app(AuditLogger::class)->log('STORE_PAY_SELECTED', 'booking', $booking->id, $actor, ['deadline' => $deadline->toIso8601String()]);

            return $booking->refresh();
        });
    }

    public function confirm(int $id, User $admin): Booking
    {
        abort_unless($admin->role === 'admin' && $admin->status->value === 'active', 403);

        return $this->locked($id, function ($booking, $slot, $payment) use ($admin) {
            $code = 'COUNTER-BOOKING-'.$booking->id;
            if (DB::table('payment_transactions')->where('payment_id', $payment->id)->where('transaction_code', $code)->exists()) {
                return $booking;
            }
            if ($booking->booking_type !== 'hospital' || $booking->status->value !== 'pending_payment'
                || $payment->method !== 'store_pay' || ! $booking->hold_expires_at || now()->gte($booking->hold_expires_at)) {
                throw ValidationException::withMessages(['booking' => 'Lịch không còn trong hạn xác nhận tại cơ sở.']);
            }
            $transaction = DB::table('payment_transactions')->insertGetId(['payment_id' => $payment->id,
                'transaction_code' => $code, 'amount' => $payment->total_amount, 'status' => 'success', 'source' => 'counter',
                'received_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('payments')->where('id', $payment->id)->update(['status' => 'paid',
                'received_amount' => $payment->total_amount, 'paid_at' => now(), 'updated_at' => now()]);
            app(AuditLogger::class)->log(AuditEvent::AU_17, 'payment_transaction', $transaction, $admin,
                ['transaction_code' => $code, 'amount' => (int) $payment->total_amount, 'source' => 'counter', 'status' => 'success']);

            return app(BookingStateMachine::class)->apply($booking, BookingEvent::T02H, 'system');
        });
    }

    private function locked(int $id, callable $action): Booking
    {
        return DB::transaction(function () use ($id, $action) {
            $ref = Booking::findOrFail($id);
            $slot = Slot::query()->lockForUpdate()->findOrFail($ref->slot_id);
            $booking = Booking::query()->lockForUpdate()->findOrFail($id);
            $payment = DB::table('payments')->where('booking_id', $id)->lockForUpdate()->first();
            abort_unless($payment, 404);

            return $action($booking, $slot, $payment);
        }, 5);
    }
}
