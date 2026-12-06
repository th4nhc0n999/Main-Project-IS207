<?php

namespace App\Services\Admin;

use App\Enums\BookingEvent;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Refund;
use App\Models\Slot;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BookingStateMachine;
use App\Services\RefundService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class NoShowAdminService
{
    public function __construct(
        protected BookingStateMachine $stateMachine
    ) {}

    /**
     * Tra cứu danh sách các lịch confirmed đã đủ điều kiện đánh dấu No-show:
     * - Bác sĩ: quá giờ bắt đầu slot 15 phút mà vé chưa check-in.
     * - Bệnh viện: quá giờ kết thúc ca 120 phút mà vé chưa check-in.
     */
    public function listEligible(): Collection
    {
        $docThresholdMinutes = (int) config('medsi.no_show_doctor_after_start_minutes', 15);
        $hospThresholdMinutes = (int) config('medsi.no_show_hospital_after_end_minutes', 120);

        // Lấy tất cả lịch confirmed kèm slot, ticket và payment
        $confirmedBookings = Booking::with(['slot', 'doctor.specialty', 'hospital', 'patientProfile', 'ticket', 'payment'])
            ->where('status', 'confirmed')
            ->get();

        $eligible = new Collection;
        $now = CarbonImmutable::now('Asia/Ho_Chi_Minh');

        foreach ($confirmedBookings as $booking) {
            $slot = $booking->slot;
            if (! $slot) {
                continue;
            }

            // Kiểm tra ticket xem đã check_in chưa
            $ticket = $booking->ticket ?? Ticket::where('booking_id', $booking->id)->first();
            $ticketStatus = $ticket?->status instanceof \App\Enums\TicketStatus
                ? $ticket->status->value
                : (string) ($ticket?->status ?? '');
            if (! $ticket || $ticketStatus !== 'issued') {
                continue;
            }

            $thresholdMinutes = $booking->booking_type === 'doctor' ? $docThresholdMinutes : $hospThresholdMinutes;
            $time = $booking->booking_type === 'doctor' ? $slot->start_time : $slot->end_time;

            // Xử lý work_date để lấy đúng định dạng Y-m-d
            $rawDate = $slot->work_date;
            if ($rawDate instanceof \DateTimeInterface) {
                $dateStr = $rawDate->format('Y-m-d');
            } else {
                $dateStr = substr((string) $rawDate, 0, 10);
            }

            $deadline = CarbonImmutable::parse("{$dateStr} {$time}", 'Asia/Ho_Chi_Minh')->addMinutes($thresholdMinutes);

            if ($now->gte($deadline)) {
                $eligible->push($booking);
            }
        }

        return $eligible;
    }

    /**
     * Admin xác nhận ghi vắng (T11):
     * - Chuyển booking sang 'no_show'.
     * - Chuyển ticket sang 'expired'.
     * - Hoàn 0đ (theo dòng 12 chính sách hoàn tiền).
     * - Ghi Audit Log có actor_id là Admin xác nhận.
     */
    public function confirmNoShow(int $bookingId, User $admin, ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($bookingId, $admin, $reason) {
            $booking = Booking::with('slot')->findOrFail($bookingId);

            // Chuyển trạng thái qua BookingStateMachine với event T11
            $updatedBooking = $this->stateMachine->apply($booking, BookingEvent::T11, $admin, [
                'reason' => $reason ?? 'Bệnh nhân không đến khám đúng giờ hẹn (Admin xác nhận ghi vắng)',
                'confirmed_by' => $admin->id,
            ]);

            // Ghi Audit Log hành động Admin xác nhận vắng mặt
            return $updatedBooking;
        });
    }

    /**
     * Tiếp nhận và xử lý khiếu nại No-show của bệnh nhân (E12 step 3 / Admin override):
     * - Nếu chấp thuận khiếu nại (bệnh nhân có lý do chính đáng: cấp cứu, tai nạn, sự cố bất khả kháng):
     *   Admin tạo yêu cầu hoàn tiền đặc biệt (theo chính sách dòng 12 Admin duyệt khiếu nại).
     * - Nếu bác bỏ: lưu ghi chú từ chối khiếu nại vào AuditLog.
     */
    public function handleComplaint(int $bookingId, string $resolution, User $admin, string $notes): array
    {
        abort_unless($admin->role === 'admin' && $admin->status->value === 'active', 403);
        if (! in_array($resolution, ['accept', 'reject'], true) || trim($notes) === '') {
            throw new InvalidArgumentException('Chọn phương án giải quyết và nhập lý do.');
        }

        return DB::transaction(function () use ($bookingId, $resolution, $admin, $notes) {
            $reference = Booking::findOrFail($bookingId);
            Slot::query()->whereKey($reference->slot_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);
            if ($booking->status->value !== 'no_show') {
                throw new InvalidArgumentException('Chỉ xử lý khiếu nại lịch no_show.');
            }
            $existing = DB::table('audit_logs')->where('action', 'NO_SHOW_COMPLAINT')->where('entity_type', 'booking')
                ->where('entity_id', $bookingId)->first();
            if ($existing) {
                $previous = json_decode($existing->changes, true);
                if ($previous['resolution'] !== $resolution) {
                    throw new InvalidArgumentException('Khiếu nại đã có quyết định khác.');
                }

                return ['booking_id' => $bookingId, 'resolution' => $resolution, 'refund' => Refund::where('refund_ref', 'complaint-'.$bookingId)->first()];
            }
            $refund = null;
            if ($resolution === 'accept') {
                $payment = DB::table('payments')->where('booking_id', $bookingId)->lockForUpdate()->first();
                if (! $payment) {
                    throw new InvalidArgumentException('Không có thanh toán để đối soát.');
                }
                $service = app(RefundService::class);
                $refund = $service->request($payment, (int) $payment->exam_fee - (int) $payment->discount_amount,
                    0, 'no_show_complaint_accepted', 'complaint-'.$bookingId, $notes);
                if ($refund) {
                    $refund = $service->transition($refund->id, 'approved', $admin);
                }
            }
            app(AuditLogger::class)->log('NO_SHOW_COMPLAINT', 'booking', $bookingId, $admin,
                ['resolution' => $resolution, 'refund_id' => $refund?->id], $notes);

            return ['booking_id' => $bookingId, 'resolution' => $resolution, 'notes' => $notes, 'refund' => $refund];
        }, 5);
    }
}
