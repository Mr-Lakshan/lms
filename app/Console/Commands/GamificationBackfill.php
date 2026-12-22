<?php

namespace App\Console\Commands;

use App\Models\AssignmentSubmission;
use App\Models\Enrollment;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\LessonProgress;
use App\Models\Organization;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\GamificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Gives points and badges for learning that happened before gamification was installed.
 * Safe to run more than once: everything is awarded at most once. No notifications are sent.
 */
class GamificationBackfill extends Command
{
    protected $signature = 'lms:gamification-backfill {--org= : Only this organization id}';

    protected $description = 'Award points and badges for past lessons, quizzes, assignments, courses and discussions';

    public function handle(GamificationService $game): int
    {
        $game->notify = false;

        $orgs = Organization::query()->when($this->option('org'), fn ($q, $id) => $q->whereKey($id))->get();
        foreach ($orgs as $org) {
            if (! $org->gamificationEnabled()) {
                $this->line("Skipping {$org->name}: gamification is off.");
                continue;
            }
            $game->ensureDefaultBadges($org);

            $students = User::where('organization_id', $org->id)->where('role', 'student')->where('is_active', true)->pluck('id');
            $events = collect();

            LessonProgress::whereIn('user_id', $students)->whereNotNull('completed_at')->with('lesson.chapter')->get()
                ->each(fn ($p) => $p->lesson && $events->push([$p->completed_at, $p->user_id, 'lesson_completed', $p->lesson, $p->lesson->chapter?->course_id]));

            QuizAttempt::whereIn('user_id', $students)->where('status', 'graded')->where('passed', true)->with('quiz')->orderBy('id')->get()
                ->each(function ($a) use ($events) {
                    if (! $a->quiz) {
                        return;
                    }
                    $at = $a->completed_at ?? $a->updated_at;
                    $courseId = $a->quiz->resolveCourse()?->id;
                    $events->push([$at, $a->user_id, 'quiz_passed', $a->quiz, $courseId]);
                    if ((float) $a->percentage >= 100) {
                        $events->push([$at, $a->user_id, 'quiz_perfect', $a->quiz, $courseId]);
                    }
                });

            AssignmentSubmission::whereIn('user_id', $students)->where('is_late', false)->whereNotNull('submitted_at')->with('assignment')->get()
                ->each(fn ($s) => $s->assignment && $events->push([$s->submitted_at, $s->user_id, 'assignment_on_time', $s->assignment, $s->assignment->course_id]));

            Enrollment::whereIn('user_id', $students)->where('status', 'completed')->with('course')->get()
                ->each(fn ($e) => $e->course && $events->push([$e->completed_at ?? $e->updated_at, $e->user_id, 'course_completed', $e->course, $e->course_id]));

            ForumTopic::whereIn('user_id', $students)->get()
                ->each(fn ($t) => $events->push([$t->created_at, $t->user_id, 'forum_post', $t, $t->course_id]));
            ForumPost::whereIn('user_id', $students)->with('topic')->get()
                ->each(fn ($p) => $p->topic && $events->push([$p->created_at, $p->user_id, 'forum_post', $p, $p->topic->course_id]));
            ForumTopic::whereNotNull('answer_post_id')->whereHas('course', fn ($q) => $q->where('organization_id', $org->id))->with('answer')->get()
                ->each(fn ($t) => $t->answer && $t->answer->user_id !== $t->user_id && $students->contains($t->answer->user_id)
                    && $events->push([$t->updated_at, $t->answer->user_id, 'forum_answer', $t->answer, $t->course_id]));

            $users = User::whereIn('id', $students)->get()->keyBy('id');
            $awarded = 0;
            foreach ($events->sortBy(fn ($e) => Carbon::parse($e[0] ?? now())->timestamp)->values() as [$at, $userId, $action, $subject, $courseId]) {
                if ($game->award($users[$userId], $action, $subject, $courseId, null, null, null, Carbon::parse($at ?? now()))) {
                    $awarded++;
                }
            }

            $this->info("{$org->name}: {$awarded} new awards for {$students->count()} students.");
        }

        $game->notify = true;

        return self::SUCCESS;
    }
}
