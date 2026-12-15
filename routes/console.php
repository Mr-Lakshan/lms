<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// LMS: remind students about assignments due within 24 hours (needs the scheduler: `php artisan schedule:run` every minute via cron).
\Illuminate\Support\Facades\Schedule::command('lms:assignment-reminders')->hourly()->withoutOverlapping();
