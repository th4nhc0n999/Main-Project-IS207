<?php

namespace App\Console\Commands;

use App\Enums\BookingEvent;
use App\Models\Booking;
use App\Models\Doctor;
use App\Models\Slot;
use App\Models\User;
use App\Services\Bkd\DoctorBookingService;
use App\Services\BookingStateMachine;
use App\Services\PatientProfileService;
use App\Services\PaymentGatewayService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PrepareBookingDemoCommand extends Command
{
    protected $signature = 'medsi:prepare-booking-demo {--doctor=doctor1@medsi.vn} {--patient=patient1@medsi.vn}';

    protected $description = 'Add synthetic booking fixtures on local/testing only; never reset accounts or existing slots';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing']) || ! config('payment.demo_gateway.enabled')) {
            $this->error('Only local/testing with PAYMENT_DEMO_GATEWAY_ENABLED=true.');

            return self::FAILURE;
        }
        $doctorUser = User::where('email', $this->option('doctor'))->where('role', 'doctor')->where('status', 'active')->first();
        $doctor = $doctorUser ? Doctor::where('user_id', $doctorUser->id)->first() : null;
        $patient = User::where('email', $this->option('patient'))->where('role', 'patient')->where('status', 'active')->first();
        if (! $doctor || ! $patient) {
            $this->error('Active demo doctor/patient accounts are required. Run seeders on a demo database first.');

            return self::FAILURE;
        }

        $result = DB::transaction(function () use ($doctor, $doctorUser, $patient) {
            User::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();
            $start = CarbonImmutable::now(config('app.timezone'))->addMinutes(max(180, (int) config('medsi.min_lead_doctor_minutes') + 30))->startOfHour()->addHour();
            $key = 'demo-confirmed-'.$doctor->id.'-'.$start->toDateString();
            $booking = Booking::where('user_id', $patient->id)->where('request_key', $key)->first();
            if (! $booking) {
                $profile = $patient->patientProfiles()->where('full_name', 'Bệnh nhân mẫu demo đặt lịch')->first();
                $profile ??= app(PatientProfileService::class)->createProfile($patient, [
                    'full_name' => 'Bệnh nhân mẫu demo đặt lịch', 'dob' => '1990-01-01', 'gender' => 'other',
                    'province' => 'Thành phố Hồ Chí Minh', 'district' => 'Quận 1', 'ward' => 'Phường Bến Nghé', 'ethnicity' => 'Kinh',
                    'identity_card_number' => sprintf('079090%06d', $patient->id),
                    'identity_card_issue_place' => 'Cục Cảnh sát QLHC về TTXH',
                    'identity_card_expiry_date' => now()->addYears(10)->format('Y-m-d'),
                    'relationship' => 'Bản thân', 'consent_agreed' => true,
                ], '127.0.0.1', 'MedSi synthetic demo command');
                $slot = $this->availableSlot($doctor, $start);
                $booking = app(DoctorBookingService::class)->create($patient, ['doctor_id' => $doctor->id,
                    'slot_id' => $slot->id, 'patient_profile_id' => $profile->id, 'request_key' => $key]);
                $gateway = app(PaymentGatewayService::class);
                $transaction = $gateway->start($booking->id, 'qr_pay', $patient);
                $gateway->callback($booking->id, $transaction->transaction_code, (int) $transaction->amount, 'success');
                $booking = app(BookingStateMachine::class)->apply($booking->fresh(), BookingEvent::T05, $doctorUser);
            }

            $bookable = $this->availableSlot($doctor, $start->addMinutes(30));

            return [$bookable, $booking->load('ticket', 'slot')];
        }, 5);
        [$bookable, $booking] = $result;
        $this->info('Bookable doctor='.$doctor->id.' slot='.$bookable->id.' '.$bookable->work_date->toDateString().' '.$bookable->start_time);
        $this->info('Synthetic booking='.$booking->id.' code='.$booking->code.' status='.$booking->status->value.' date='.$booking->slot->work_date->toDateString().' ticket='.$booking->ticket?->ticket_code);
        if (! $booking->slot->work_date->isToday()) {
            $this->warn('Check-in is only valid on the appointment date; this late preparation created a future-day fixture.');
        }

        return self::SUCCESS;
    }

    private function availableSlot(Doctor $doctor, CarbonImmutable $start): Slot
    {
        for ($attempt = 0; $attempt < 48; $attempt++, $start = $start->addMinutes(30)) {
            $end = $start->addMinutes(30);
            if (! $end->isSameDay($start)) {
                continue;
            }
            $overlapping = Slot::where('owner_type', 'doctor')->where('owner_id', $doctor->id)
                ->whereDate('work_date', $start->toDateString())->where('start_time', '<', $end->format('H:i:s'))
                ->where('end_time', '>', $start->format('H:i:s'))->get();
            if ($overlapping->isNotEmpty()) {
                if ($overlapping->count() === 1) {
                    $slot = $overlapping->first();
                    if ($slot->start_time === $start->format('H:i:s') && $slot->end_time === $end->format('H:i:s')
                        && $slot->specialty_id === $doctor->specialty_id && $slot->capacity === 1
                        && $slot->booked_count === 0 && $slot->status === 'available') {
                        return $slot;
                    }
                }

                continue;
            }

            return Slot::create(['owner_type' => 'doctor', 'owner_id' => $doctor->id,
                'specialty_id' => $doctor->specialty_id, 'work_date' => $start->toDateString(), 'start_time' => $start->format('H:i:s'),
                'end_time' => $end->format('H:i:s'), 'capacity' => 1, 'booked_count' => 0, 'status' => 'available']);
        }
        throw new \RuntimeException('No free non-overlapping demo slot within 24 hours.');
    }
}
