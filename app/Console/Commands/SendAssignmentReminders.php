<?php

namespace App\Console\Commands;

use App\Models\Assignment;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\AssignmentDueNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reminds students about assignments due in the next 24 hours that they haven't handed in.
 * Each student gets one reminder per assignment. Scheduled hourly (routes/console.php).
 */
class SendAssignmentReminders extends Command
{
    protected $signature = 'lms:assignment-reminders {--hours=24 : Remind this many hours before the due date}';

    protected $description = 'Notify students about assignments due soon that they have not submitted';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $sent = 0;

        $assignments = Assignment::visible()
            ->whereBetween('due_at', [now(), now()->addHours($hours)])
            ->with(['course.organization', 'course.teacher'])
            ->get();

        foreach ($assignments as $assignment) {
            $studentIds = Enrollment::where('course_id', $assignment->course_id)
                ->where('status', 'active')
                ->pluck('user_id')
                ->diff($assignment->submissions()->pluck('user_id'))
                ->diff(DB::table('assignment_reminders')->where('assignment_id', $assignment->id)->pluck('user_id'));

            if ($studentIds->isEmpty()) {
                continue;
            }

            User::whereIn('id', $studentIds)->where('is_active', true)->where('role', 'student')
                ->each(function (User $student) use ($assignment, &$sent) {
                    // Record first, so a mail error can't cause repeat reminders.
                    $inserted = DB::table('assignment_reminders')->insertOrIgnore([
                        'assignment_id' => $assignment->id, 'user_id' => $student->id, 'sent_at' => now(),
                    ]);
                    if ($inserted) {
                        $student->notify(new AssignmentDueNotification($assignment));
                        $sent++;
                    }
                });
        }

        $this->info("Sent {$sent} reminder(s) for {$assignments->count()} assignment(s) due within {$hours}h.");

        return self::SUCCESS;
    }
}
