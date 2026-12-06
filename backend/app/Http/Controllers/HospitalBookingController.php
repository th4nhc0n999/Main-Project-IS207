<?php

namespace App\Http\Controllers;

use App\Enums\AuditEvent;
use App\Enums\BookingEvent;
use App\Enums\BookingStatus;
use App\Exceptions\Booking\InvalidBookingTransitionException;
use App\Models\Booking;
use App\Models\Slot;
use App\Services\AuditLogger;
use App\Services\BookingReadService;
use App\Services\BookingStateMachine;
use App\Services\HospitalSlotAvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HospitalBookingController extends Controller
{
    public function hospitals(): JsonResponse
    {
        $exams = DB::table('exam_types as e')->leftJoin('specialties as s', 's.id', '=', 'e.specialty_id')
            ->whereNull('e.deleted_at')->orderBy('e.name')
            ->get(['e.hospital_id', 'e.name', 'e.price', 's.name as specialty'])->groupBy('hospital_id');
        $hospitals = DB::table('hospitals')->whereNull('deleted_at')->orderBy('name')
            ->get(['id', 'name', 'address', 'city', 'description']);
        foreach ($hospitals as $hospital) {
            $hospital->exam_types = $exams->get($hospital->id, collect())->values();
        }

        return response()->json(['data' => $hospitals]);
    }

    public function options(Request $request, int $hospital): JsonResponse
    {
        $record = $this->hospital($hospital);
        app(HospitalSlotAvailabilityService::class)->ensure($hospital);
        $exams = DB::table('exam_types')->where('hospital_id', $hospital)->whereNull('deleted_at')->orderBy('name')->get();
        $specialtyIds = $exams->pluck('specialty_id')->filter();
        if ($exams->contains('specialty_id', null)) {
            $specialtyIds = $specialtyIds->merge(DB::table('slots')->where('owner_type', 'hospital')
                ->where('owner_id', $hospital)->where('work_date', '>=', today()->toDateString())->distinct()->pluck('specialty_id'));
        }
        $specialties = DB::table('specialties')->whereIn('id', $specialtyIds->unique())
            ->orderBy('name')->get(['id', 'code', 'name']);
        $profiles = DB::table('patient_profiles')->where('user_id', $request->user()->id)->whereNull('deleted_at')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('patient_consents')->whereColumn('patient_profile_id', 'patient_profiles.id')
                ->whereColumn('patient_consents.user_id', 'patient_profiles.user_id')->where('is_agreed', true)->whereNull('revoked_at'))
            ->orderByDesc('is_default')->get(['id', 'full_name', 'relationship']);

        return response()->json(['data' => [
            'hospital' => $record, 'exam_types' => $exams, 'specialties' => $specialties, 'profiles' => $profiles,
            'service_fee' => (int) config('medsi.service_fee_amount'),
        ]]);
    }

    public function slots(Request $request, int $hospital): JsonResponse
    {
        $this->hospital($hospital);
        $data = $request->validate([
            'specialty_id' => ['nullable', 'integer', 'exists:specialties,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        // Also recover immediately after deploy or scheduler downtime.
        app(HospitalSlotAvailabilityService::class)->ensure($hospital);
        $query = Slot::query()->where('owner_type', 'hospital')->where('owner_id', $hospital)
            ->where('status', 'available')->whereColumn('booked_count', '<', 'capacity')
            ->whereRaw("CONCAT(work_date, ' ', start_time) >= ?", [now()->addDays((int) config('medsi.min_lead_hospital_days'))->format('Y-m-d H:i:s')])
            ->whereRaw("CONCAT(work_date, ' ', start_time) <= ?", [now()->addDays((int) config('medsi.max_advance_days'))->format('Y-m-d H:i:s')]);
        if (isset($data['specialty_id'])) {
            $query->where('specialty_id', $data['specialty_id']);
        }
        if (isset($data['date'])) {
            $query->where('work_date', $data['date']);
        }

        return response()->json(['data' => $query->orderBy('work_date')->orderBy('start_time')->get()->map(fn (Slot $slot) => [
            'id' => $slot->id, 'specialty_id' => $slot->specialty_id,
            'work_date' => $slot->work_date->toDateString(), 'start_time' => $slot->start_time, 'end_time' => $slot->end_time,
            'capacity' => $slot->capacity, 'booked_count' => $slot->booked_count,
            'remaining_capacity' => $slot->capacity - $slot->booked_count,
        ])]);
    }

    public function createSlot(Request $request, int $hospital): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $this->hospital($hospital);
        $data = $request->validate([
            'specialty_id' => ['required', 'integer', 'exists:specialties,id'],
            'work_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);
        // Serialize creation for a hospital; no new queue/counter table is needed.
        $slot = DB::transaction(function () use ($hospital, $data) {
            DB::table('hospitals')->where('id', $hospital)->lockForUpdate()->firstOrFail();
            $exists = Slot::query()->where('owner_type', 'hospital')->where('owner_id', $hospital)
                ->where('specialty_id', $data['specialty_id'])->where('work_date', $data['work_date'])
                ->where('start_time', $data['start_time'].':00')->exists();
            if ($exists) {
                throw ValidationException::withMessages(['start_time' => 'Ca khám đã tồn tại cho chuyên khoa này.']);
            }

            $slot = Slot::query()->create([...$data, 'owner_type' => 'hospital', 'owner_id' => $hospital]);
            app(AuditLogger::class)->log(AuditEvent::AU_19, 'slot', $slot->id, auth()->user(),
                ['capacity' => $slot->capacity, 'status' => $slot->status]);

            return $slot;
        });

        return response()->json(['data' => $slot], 201);
    }

    public function store(Request $request, BookingStateMachine $stateMachine, BookingReadService $read): JsonResponse
    {
        abort_unless($request->user()->role === 'patient', 403);
        $data = $request->validate([
            'hospital_id' => ['required', 'integer', Rule::exists('hospitals', 'id')->whereNull('deleted_at')],
            'specialty_id' => ['required', 'integer', 'exists:specialties,id'],
            'exam_type_id' => ['required', 'integer'], 'slot_id' => ['required', 'integer', 'exists:slots,id'],
            'patient_profile_id' => ['required', 'integer'],
            'request_key' => ['required', 'string', 'max:64'],
            'symptoms' => ['nullable', 'string', 'max:'.config('medsi.symptoms_max_length')],
            'doctor_id' => ['prohibited'], 'user_id' => ['prohibited'], 'patient_snapshot' => ['prohibited'],
            'status' => ['prohibited'], 'total_amount' => ['prohibited'],
        ]);
        $slot = Slot::query()->findOrFail($data['slot_id']);
        if ((int) $slot->specialty_id !== (int) $data['specialty_id']) {
            throw ValidationException::withMessages(['specialty_id' => 'Chuyên khoa không khớp ca khám.']);
        }
        $booking = new Booking([
            'user_id' => $request->user()->id, 'booking_type' => 'hospital', 'doctor_id' => null,
            'hospital_id' => $data['hospital_id'], 'exam_type_id' => $data['exam_type_id'],
            'slot_id' => $slot->id, 'patient_profile_id' => $data['patient_profile_id'],
            'request_key' => $data['request_key'], 'symptoms' => $data['symptoms'] ?? null,
        ]);
        $booking = $stateMachine->apply($booking, BookingEvent::T01, $request->user(), ['ip_address' => $request->ip()]);

        return response()->json(['data' => $read->detail($request->user(), $booking->id)], $booking->wasRecentlyCreated ? 201 : 200);
    }

    public function cancel(Request $request, int $booking, BookingStateMachine $stateMachine, BookingReadService $read): JsonResponse
    {
        $instance = Booking::query()->findOrFail($booking);
        abort_unless((int) $instance->user_id === (int) $request->user()->id || $request->user()->role === 'admin', 403, 'Bạn không có quyền thao tác trên lịch này.');

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $event = match ($instance->status) {
            BookingStatus::PENDING_PAYMENT => BookingEvent::T04,
            BookingStatus::CONFIRMED => BookingEvent::T10,
            default => throw ValidationException::withMessages(['status' => 'Không thể hủy lịch ở trạng thái '.$instance->status->value.'.']),
        };

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($event === BookingEvent::T10 && $reason === '') {
            throw ValidationException::withMessages(['reason' => 'Vui lòng cung cấp lý do hủy lịch.']);
        }
        if ($reason === '') {
            $reason = 'Bệnh nhân hủy giữ chỗ';
        }

        try {
            $updated = $stateMachine->apply($instance, $event, $request->user(), [
                'reason' => $reason,
                'ip_address' => $request->ip(),
            ]);
        } catch (InvalidBookingTransitionException $e) {
            $slot = $instance->slot;
            $cutoff = CarbonImmutable::parse($slot->work_date->toDateString().' '.$slot->start_time)->subHours((int) config('medsi.free_cancel_hours', 24));
            $closed = $request->user()->role === 'patient' && $instance->status === BookingStatus::CONFIRMED && now()->gt($cutoff);

            return response()->json(['message' => $e->getMessage(),
                'code' => $closed ? 'CANCELLATION_WINDOW_CLOSED' : 'INVALID_BOOKING_TRANSITION',
                'server_time' => now()->toIso8601String(), 'cancellation_cutoff' => $cutoff->toIso8601String()], 422);
        }

        return response()->json([
            'message' => $event === BookingEvent::T10
                ? 'Đã hủy lịch khám thành công. Yêu cầu hoàn tiền đã được chuyển đến bộ phận tài chính.'
                : 'Đã hủy giữ chỗ thành công.',
            'data' => $read->detail($request->user(), $updated->id),
        ]);
    }

    private function hospital(int $id): object
    {
        return DB::table('hospitals')->where('id', $id)->whereNull('deleted_at')->firstOrFail();
    }
}
