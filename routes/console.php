<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// LMS: remind students about assignments due within 24 hours (needs the scheduler: `php artisan schedule:run` every minute via cron).
\Illuminate\Support\Facades\Schedule::command('lms:assignment-reminders')->hourly()->withoutOverlapping();

// LMS: remind students about live classes starting within the hour (needs the scheduler cron).
\Illuminate\Support\Facades\Schedule::command('lms:live-class-reminders')->everyFiveMinutes()->withoutOverlapping();

// LMS: remind students 3 days before their plan ends (needs the scheduler cron).
\Illuminate\Support\Facades\Schedule::command('lms:subscription-reminders')->dailyAt('09:10')->withoutOverlapping();

// LMS: delete activity log entries older than the retention period (System Settings → Security, default 365 days).
\Illuminate\Support\Facades\Schedule::command('lms:prune-activity')->dailyAt('03:20')->withoutOverlapping();

// LMS: nightly backup of the database and uploads (System Settings → Backups; on by default, keeps the last 7).
\Illuminate\Support\Facades\Schedule::command('lms:backup')->dailyAt('02:30')->withoutOverlapping();
