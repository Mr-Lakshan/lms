<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Notifications\SubscriptionExpiringNotification;
use Illuminate\Console\Command;

/** Tells students 3 days before their plan ends (once per period). Scheduled daily. */
class SendSubscriptionReminders extends Command
{
    protected $signature = 'lms:subscription-reminders {--days=3}';

    protected $description = 'Remind students whose plan ends soon';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $subs = Subscription::active()->whereNull('reminder_sent_at')
            ->where('ends_at', '<=', now()->addDays($days))->with('user', 'plan')->get();

        foreach ($subs as $sub) {
            $sub->forceFill(['reminder_sent_at' => now()])->save();
            if ($sub->user?->is_active) {
                $sub->user->notify(new SubscriptionExpiringNotification($sub));
            }
        }

        $this->info("Sent {$subs->count()} plan reminder(s).");

        return self::SUCCESS;
    }
}
