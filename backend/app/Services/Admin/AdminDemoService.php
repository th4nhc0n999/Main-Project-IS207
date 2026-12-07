<?php

namespace App\Services\Admin;

use App\Enums\AuditEvent;
use App\Enums\BookingEvent;
use App\Models\Booking;
use App\Models\Slot;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BookingStateMachine;
use App\Services\PaymentGatewayService;
use App\Services\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminDemoService
{
    public function __construct(protected BookingStateMachine $stateMachine) {}

    private function authorize(User $admin): void
    {
        abort_unless($admin->role === 'admin' && $admin->status->value === 'active'
            && config('payment.demo_gateway.enabled'), 403, 'Chế độ demo chưa bật.');
    }

    public function simulatePaymentSuccess(Booking $booking, User $admin, array $metadata = []): Booking
    {
        $this->authorize($admin);

        return DB::transaction(function () use ($booking, $admin) {
            Slot::query()->whereKey($booking->slot_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if ($booking->status->value !== 'pending_payment' || ! $booking->hold_expires_at || now()->gte($booking->hold_expires_at)) {
                throw ValidationException::withMessages(['booking' => 'Lịch không còn trong hạn thanh toán.']);
            }
            $payment = app(PaymentService::class)->create($booking);
            if ($payment->method === 'store_pay') {
                throw ValidationException::withMessages(['method' => 'Thanh toán tại cơ sở đã ngừng. Lịch sử cũ cần đối soát qua hỗ trợ.']);
            }
            $awaitingMomo = DB::table('payment_transactions')->where('payment_id', $payment->id)
                ->where('status', 'pending')->where('transaction_code', 'like', 'MOMO-%')->exists();
            if ($awaitingMomo) {
                throw ValidationException::withMessages(['method' => 'Giao dịch MoMo đang chờ kết quả từ cổng thanh toán.']);
            }
            DB::table('payments')->where('id', $payment->id)->update(['method' => 'qr_pay', 'updated_at' => now()]);
            app(PaymentGatewayService::class)->callback($booking->id, 'TX-DEMO-'.Str::uuid(),
                (int) $payment->total_amount, 'success', 'demo_admin', $admin);

            return $booking->refresh();
        }, 5);
    }

    public function overrideDoctorDecision(Booking $booking, string $decision, User $admin, ?string $reason = null): Booking
    {
        $this->authorize($admin);
        if (! in_array($decision, ['approve', 'reject'], true) || trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Chọn quyết định và nhập lý do.']);
        }

        return DB::transaction(function () use ($booking, $decision, $admin, $reason) {
            $result = $this->stateMachine->apply($booking, $decision === 'approve' ? BookingEvent::T05 : BookingEvent::T06,
                $admin, ['reason' => $reason]);
            app(AuditLogger::class)->log(AuditEvent::AU_17, 'booking', $booking->id, $admin,
                ['decision' => $decision, 'reject_reason' => $decision === 'reject' ? $reason : null, 'source' => 'demo_admin'], $reason);

            return $result;
        });
    }
}
