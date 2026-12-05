<?php

namespace App\Console\Commands;

use App\Services\HospitalSlotAvailabilityService;
use Illuminate\Console\Command;

class EnsureHospitalSlotsCommand extends Command
{
    protected $signature = 'medsi:ensure-hospital-slots';

    protected $description = 'Fill missing hospital morning/afternoon shifts for the next seven bookable days';

    public function handle(HospitalSlotAvailabilityService $availability): int
    {
        $this->info('Hospital shifts created: '.$availability->ensure());

        return self::SUCCESS;
    }
}
