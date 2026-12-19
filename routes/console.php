<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Keep earthquake data up to date while preventing
// concurrent scheduled synchronization runs.
Schedule::command('earthquakes:sync')
    ->everyMinute()
    ->withoutOverlapping(5);
