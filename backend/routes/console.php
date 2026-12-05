<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('medsi:process-expiries')->everyMinute()->withoutOverlapping();
Schedule::command('medsi:ensure-hospital-slots')->everyMinute()->withoutOverlapping();
