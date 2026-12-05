<?php

namespace App\Services;

use App\Enums\AuditEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class HospitalSlotAvailabilityService
{
    /** Fill missing shifts only; existing reservations and closures remain authoritative. */
    public function ensure(?int $hospitalId = null): int
    {
        if (! config('medsi.hospital_schedule.enabled', true)) {
            return 0;
        }

        $earliest = CarbonImmutable::now()->addDays((int) config('medsi.min_lead_hospital_days', 1));
        $shifts = config('medsi.hospital_schedule.shifts');
        $first = $earliest->startOfDay();
        // After the final shift's booking cutoff, start with the next bookable day.
        if (! collect($shifts)->contains(fn ($shift) => $first->setTimeFromTimeString($shift['start_time'])->gte($earliest))) {
            $first = $first->addDay();
        }
        $days = (int) config('medsi.hospital_schedule.days', 7);
        $last = $first->addDays($days - 1);
        $maximum = CarbonImmutable::now()->addDays((int) config('medsi.max_advance_days', 30));
        $hospitals = DB::table('hospitals')->whereNull('deleted_at')
            ->when($hospitalId !== null, fn ($query) => $query->where('id', $hospitalId))->pluck('id');

        $created = 0;
        foreach ($hospitals as $id) {
            $created += DB::transaction(function () use ($id, $first, $last, $earliest, $maximum, $shifts, $days) {
                // Shares the hospital lock with manual slot creation; safe across workers.
                $hospital = DB::table('hospitals')->where('id', $id)->whereNull('deleted_at')->lockForUpdate()->first();
                if (! $hospital) {
                    return 0;
                }
                $exams = DB::table('exam_types')->where('hospital_id', $id)->whereNull('deleted_at')->get(['specialty_id']);
                // A general examination can be booked for any specialty, matching booking validation.
                $specialties = $exams->contains('specialty_id', null)
                    ? DB::table('specialties')->pluck('id') : $exams->pluck('specialty_id')->unique();
                $existing = DB::table('slots')->where('owner_type', 'hospital')->where('owner_id', $id)
                    ->whereBetween('work_date', [$first->toDateString(), $last->toDateString()])->get();
                $rows = [];
                $stamp = now();
                foreach ($specialties as $specialty) {
                    for ($offset = 0; $offset < $days; $offset++) {
                        $date = $first->addDays($offset);
                        foreach ($shifts as $shift) {
                            $start = $date->setTimeFromTimeString($shift['start_time']);
                            if ($start->lt($earliest) || $start->gt($maximum)) {
                                continue;
                            }
                            // A custom, full or blocked overlapping shift must never be bypassed.
                            if ($existing->contains(fn ($slot) => (int) $slot->specialty_id === (int) $specialty
                                && $slot->work_date === $date->toDateString()
                                && $slot->start_time < $shift['end_time'] && $slot->end_time > $shift['start_time'])) {
                                continue;
                            }
                            $row = ['owner_type' => 'hospital', 'owner_id' => $id, 'specialty_id' => $specialty,
                                'work_date' => $date->toDateString(), 'start_time' => $shift['start_time'],
                                'end_time' => $shift['end_time'], 'capacity' => $shift['capacity'],
                                'booked_count' => 0, 'status' => 'available', 'created_at' => $stamp, 'updated_at' => $stamp];
                            $rows[] = $row;
                            $existing->push((object) $row);
                        }
                    }
                }
                if ($rows === []) {
                    return 0;
                }
                // The natural unique key also protects against concurrent legacy/admin writers.
                DB::table('slots')->upsert($rows,
                    ['owner_type', 'owner_id', 'specialty_id', 'work_date', 'start_time'], ['owner_id']);
                app(AuditLogger::class)->log(AuditEvent::AU_19, 'hospital', (int) $id, 'system', [
                    'event' => 'rolling_shifts_generated', 'slot_count' => count($rows),
                    'from_date' => $first->toDateString(), 'to_date' => $last->toDateString(),
                ]);

                return count($rows);
            }, 3);
        }

        return $created;
    }
}
