<?php

namespace App\Services\Admin;

use App\Enums\BookingEvent;
use App\Models\Booking;
use App\Models\User;
use App\Services\BookingStateMachine;
use Illuminate\Database\Eloquent\Collection;

class BookingAdminService
{
    /**
     * Lấy danh sách lịch hẹn, có thể lọc theo nhiều tiêu chí.
     *
     * @param  array  $filters  [status, booking_type, doctor_id, hospital_id, from_date, to_date]
     */
    public function list(array $filters = []): Collection
    {
        $query = Booking::with([
            'user',
            'patientProfile',
            'doctor.specialty',
            'hospital',
            'examType',
            'slot',
            'payment',
            'ticket',
            'cancelledByUser:id,name,role',
            'decidedByUser:id,name,role',
        ]);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['booking_type'])) {
            $query->where('booking_type', $filters['booking_type']);
        }

        if (! empty($filters['doctor_id'])) {
            $query->where('doctor_id', $filters['doctor_id']);
        }

        if (! empty($filters['hospital_id'])) {
            $query->where('hospital_id', $filters['hospital_id']);
        }

        if (! empty($filters['from_date'])) {
            $query->whereDate('created_at', '>=', $filters['from_date']);
        }

        if (! empty($filters['to_date'])) {
            $query->whereDate('created_at', '<=', $filters['to_date']);
        }

        return $query->orderByDesc('created_at')->get();
    }

    /**
     * Lấy chi tiết 1 booking.
     */
    public function find(int $id): Booking
    {
        return Booking::with([
            'user',
            'patientProfile',
            'doctor.specialty',
            'hospital',
            'examType',
            'slot',
            'payment',
            'ticket',
            'cancelledByUser:id,name,role',
            'decidedByUser:id,name,role',
        ])->findOrFail($id);
    }

    /**
     * Cập nhật trạng thái booking (Admin duyệt / từ chối / hoàn thành).
     *
     * @param  string  $status  (confirmed|rejected|cancelled|completed)
     */
    public function updateStatus(int $id, string $status, ?string $note = null): Booking
    {
        $admin = auth()->user();
        abort_unless($admin?->role === 'admin', 403);
        if (trim((string) $note) === '') {
            throw new \InvalidArgumentException('Thao tác thủ công bắt buộc có lý do.');
        }
        $booking = Booking::findOrFail($id);
        $event = match ($status) {
            'confirmed' => BookingEvent::T05,
            'rejected' => BookingEvent::T06,
            'checked_in' => BookingEvent::T09,
            'completed' => BookingEvent::T12,
            'no_show' => BookingEvent::T11,
            'cancelled' => match ($booking->status->value) {
                'pending_payment' => BookingEvent::T04,
                'pending_approval' => BookingEvent::T08,
                'checked_in' => BookingEvent::T13,
                default => BookingEvent::T10,
            },
            default => throw new \InvalidArgumentException('Trạng thái không hợp lệ.'),
        };

        return app(BookingStateMachine::class)->apply($booking, $event, $admin, ['reason' => $note]);
    }

    /**
     * Thống kê tổng quan cho Dashboard Admin.
     */
    public function getDashboardStats(): array
    {
        return [
            'total_bookings' => Booking::count(),
            'pending_bookings' => Booking::where('status', 'pending')->count(),
            'confirmed_bookings' => Booking::where('status', 'confirmed')->count(),
            'completed_bookings' => Booking::where('status', 'completed')->count(),
            'cancelled_bookings' => Booking::whereIn('status', ['cancelled', 'rejected'])->count(),
            'total_users' => User::count(),
            'total_patients' => User::where('role', 'patient')->count(),
        ];
    }
}
