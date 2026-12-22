<?php

namespace App\Console\Commands;

use App\Models\LiveClass;
use App\Notifications\LiveClassReminderNotification;
use App\Services\LiveClassService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Reminds students about live classes starting within the next hour (once per class). Scheduled every 5 minutes. */
class SendLiveClassReminders extends Command
{
    protected $signature = 'lms:live-class-reminders {--minutes=60 : Remind this many minutes before the start}';

    protected $description = 'Notify students about live classes that start soon';

    public function handle(LiveClassService $service): int
    {
        $minutes = max(5, (int) $this->option('minutes'));
        $sent = 0;

        $classes = LiveClass::whereNull('cancelled_at')->whereNull('reminder_sent_at')
            ->whereBetween('starts_at', [now(), now()->addMinutes($minutes)])
            ->with('course')->get();

        foreach ($classes as $class) {
            // Mark first, so a mail error can't cause a second reminder.
            $class->forceFill(['reminder_sent_at' => now()])->save();
            $students = $service->students($class);
            Notification::send($students, new LiveClassReminderNotification($class));
            $sent += $students->count();
        }

        $this->info("Sent {$sent} reminder(s) for {$classes->count()} live class(es).");

        return self::SUCCESS;
    }
}
