<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\BookingEvent;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\BookingStateMachine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminBookingOverrideController extends Controller
{
    /**
     * Admin cancels a booking on behalf of patient under 24 hours (S4-35, E08, T10).
     * Refunds 50% of exam fee, 0% service fee according to PAY_POLICY row 2.
     */
    public function cancel(
        Request $request,
        int $id,
        BookingStateMachine $stateMachine
    ): JsonResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'reason_code' => ['nullable', 'string', 'max:30'],
        ]);

        $admin = $request->user();

        return DB::transaction(function () use ($id, $validated, $admin, $stateMachine) {
            $booking = Booking::query()->findOrFail($id);
            DB::table('slots')->where('id', $booking->slot_id)->lockForUpdate()->first();
            $booking = Booking::query()->lockForUpdate()->findOrFail($id);

            // Execute transition via BookingStateMachine
            $updatedBooking = $stateMachine->apply(
                $booking,
                match ($booking->status->value) {
                    'pending_payment' => BookingEvent::T04,
                    'pending_approval' => BookingEvent::T08,
                    'checked_in' => BookingEvent::T13,
                    default => BookingEvent::T10,
                },
                $admin,
                [
                    'reason' => $validated['reason'],
                    'reason_code' => $validated['reason_code'] ?? 'ADMIN_OVERRIDE_CANCEL',
                ]
            );

            // Query the refund created by T10 via StateMachine / RefundService
            $refundAmount = (int) (DB::table('refunds')
                ->where('booking_id', $booking->id)
                ->where('refund_ref', 'booking-'.$booking->id.'-T10')
                ->value('amount')
                ?? DB::table('refunds')->where('booking_id', $booking->id)->latest('id')->value('amount')
                ?? 0);

            return response()->json([
                'message' => 'Admin đã huỷ lịch và áp dụng chính sách hoàn tiền tương ứng.',
                'booking' => $updatedBooking,
                'refund_amount' => $refundAmount,
            ]);
        });
    }

    /**
     * Admin manually records check-in (T09, AU-14).
     */
    public function manualCheckIn(
        Request $request,
        int $id,
        BookingStateMachine $stateMachine
    ): JsonResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $admin = $request->user();

        $booking = Booking::query()->findOrFail($id);
        $updatedBooking = $stateMachine->apply(
            $booking,
            BookingEvent::T09,
            $admin,
            ['reason' => $validated['reason'] ?? 'Admin ghi nhận check-in thủ công']
        );

        return response()->json([
            'message' => 'Ghi nhận check-in thủ công thành công.',
            'booking' => $updatedBooking,
        ]);
    }

    /**
     * Admin manually records visit completion (T12, AU-15).
     */
    public function manualComplete(
        Request $request,
        int $id,
        BookingStateMachine $stateMachine
    ): JsonResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $admin = $request->user();

        $booking = Booking::query()->findOrFail($id);
        $updatedBooking = $stateMachine->apply(
            $booking,
            BookingEvent::T12,
            $admin,
            ['reason' => $validated['reason'] ?? 'Admin ghi nhận hoàn thành khám thủ công']
        );

        return response()->json([
            'message' => 'Ghi nhận hoàn thành khám thành công.',
            'booking' => $updatedBooking,
        ]);
    }

    /**
     * Admin manually confirms no-show (T11, AU-16, E12).
     */
    public function manualNoShow(
        Request $request,
        int $id,
        BookingStateMachine $stateMachine
    ): JsonResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $admin = $request->user();

        $booking = Booking::query()->findOrFail($id);
        $updatedBooking = $stateMachine->apply(
            $booking,
            BookingEvent::T11,
            $admin,
            ['reason' => $validated['reason'] ?? 'Admin xác nhận bệnh nhân không đến khám (No-Show)']
        );

        return response()->json([
            'message' => 'Xác nhận vắng mặt (No-Show) thành công.',
            'booking' => $updatedBooking,
        ]);
    }
}
