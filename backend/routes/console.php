<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Due dates are minute-precise, so look every minute. withoutOverlapping keeps a slow run
// from being doubled up by the next one.
Schedule::command('helpnest:flag-sla-breaches')->everyMinute()->withoutOverlapping();

// Closing is measured in days, so once an hour is close enough and keeps the work small.
Schedule::command('helpnest:close-solved-tickets')->hourly()->withoutOverlapping();
