<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\ProgressService;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index(ProgressService $progress)
    {
        $user = Auth::user();

        $enrollments = Enrollment::where('user_id', $user->id)
            ->whereIn('status', ['active', 'completed'])
            ->whereHas('course')
            ->with(['course.teacher', 'lastLesson'])
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->latest('last_accessed_at')
            ->latest('enrolled_at')
            ->get();

        $courseIds = $enrollments->pluck('course_id');
        $graded = QuizAttempt::where('user_id', $user->id)->where('status', 'graded');

        $stats = [
            'enrolled' => $enrollments->where('status', 'active')->count(),
            'completed' => $enrollments->where('status', 'completed')->count(),
            'certificates' => $user->certificates()->valid()->count(),
            'lessons_completed' => LessonProgress::where('user_id', $user->id)->whereNotNull('completed_at')->count(),
            'time_spent' => ProgressService::formatDuration($progress->timeSpent($user)),
            'average_score' => round((float) (clone $graded)->avg('percentage'), 1),
            'available_courses' => Course::where('organization_id', $user->organization_id)
                ->where('status', 'published')
                ->whereNotIn('id', $courseIds)
                ->count(),
        ];

        // Quizzes in my active courses that I haven't passed yet.
        $passed = QuizAttempt::where('user_id', $user->id)->where('status', 'graded')->where('passed', true)->pluck('quiz_id');
        $activeCourseIds = $enrollments->where('status', 'active')->pluck('course_id');

        $upcoming_quizzes = Quiz::whereIn('course_id', $activeCourseIds)
            ->where('is_published', true)
            ->whereNotIn('id', $passed)
            ->whereHas('questions')
            ->where(fn ($q) => $q->whereNull('lesson_id')->orWhereHas('lesson', fn ($l) => $l->where('is_published', true)))
            ->with(['course', 'lesson'])
            ->withCount('questions')
            // One query for "waiting for grading" / "in progress", not two per quiz.
            ->withExists([
                'attempts as user_pending' => fn ($q) => $q->where('user_id', $user->id)->where('status', 'completed'),
                'attempts as user_in_progress' => fn ($q) => $q->where('user_id', $user->id)->where('status', 'in_progress'),
            ])
            ->limit(6)
            ->get();

        // Assignments still to hand in, nearest deadline first.
        $upcoming_assignments = \App\Models\Assignment::visible()
            ->whereIn('course_id', $activeCourseIds)
            ->with(['course:id,title', 'submissions' => fn ($q) => $q->where('user_id', $user->id)])
            ->get()
            ->filter(function ($a) {
                $sub = $a->submissions->first();
                return $sub ? $sub->isReturned() : ! $a->isClosed();
            })
            ->sortBy(fn ($a) => $a->due_at?->timestamp ?? PHP_INT_MAX)
            ->take(5)
            ->values();

        // Recent activity: lessons opened/completed and quiz attempts, newest first.
        $lessonActivity = LessonProgress::where('user_id', $user->id)
            ->with('lesson.chapter.course')
            ->latest('last_viewed_at')
            ->take(8)
            ->get()
            ->filter(fn ($p) => $p->lesson?->chapter?->course)
            ->map(fn ($p) => [
                'when' => $p->completed_at && $p->completed_at->gte($p->last_viewed_at ?? $p->completed_at) ? $p->completed_at : $p->last_viewed_at,
                'icon' => $p->completed_at ? 'done' : 'view',
                'text' => ($p->completed_at ? 'Completed ' : 'Opened ') . $p->lesson->title,
                'sub' => $p->lesson->chapter->course->title,
                'url' => route('student.courses.lesson', [$p->lesson->chapter->course_id, $p->lesson_id]),
            ]);

        $quizActivity = QuizAttempt::where('user_id', $user->id)
            ->whereIn('status', ['completed', 'graded'])
            ->with('quiz.course')
            ->latest('completed_at')
            ->take(8)
            ->get()
            ->map(fn ($a) => [
                'when' => $a->completed_at,
                'icon' => $a->isPendingReview() ? 'pending' : ($a->passed ? 'pass' : 'fail'),
                'text' => ($a->isPendingReview() ? 'Submitted ' : ($a->passed ? 'Passed ' : 'Took ')) . ($a->quiz->title ?? 'quiz')
                    . ($a->isPendingReview() ? '' : ' (' . rtrim(rtrim(number_format((float) $a->percentage, 1), '0'), '.') . '%)'),
                'sub' => $a->quiz?->course?->title,
                'url' => route('quizzes.result', $a),
            ]);

        $assignmentActivity = \App\Models\AssignmentSubmission::where('user_id', $user->id)
            ->with('assignment.course')
            ->latest('updated_at')
            ->take(8)
            ->get()
            ->filter(fn ($s) => $s->assignment)
            ->map(fn ($s) => [
                'when' => $s->graded_at ?? $s->returned_at ?? $s->submitted_at,
                'icon' => match (true) {
                    $s->isGraded() => $s->passed === false ? 'fail' : 'pass',
                    $s->isReturned() => 'pending',
                    default => 'view',
                },
                'text' => match (true) {
                    $s->isGraded() => 'Graded: ' . $s->assignment->title . ' (' . $s->score_label . ')',
                    $s->isReturned() => 'Returned for changes: ' . $s->assignment->title,
                    default => 'Submitted ' . $s->assignment->title,
                },
                'sub' => $s->assignment->course?->title,
                'url' => route('student.courses.lesson', [$s->assignment->course_id, $s->assignment->lesson_id]),
            ]);

        $recent_activity = $lessonActivity->concat($quizActivity)->concat($assignmentActivity)
            ->filter(fn ($a) => $a['when'])
            ->sortByDesc('when')
            ->take(8)
            ->values();

        $certificates = $user->certificates()->valid()->latest('issued_at')->take(3)->get();

        $announcements = \App\Models\Announcement::visibleTo($user)
            ->with(['course', 'author', 'organization', 'reads' => fn ($r) => $r->where('user_id', $user->id)])
            ->ordered()
            ->take(3)
            ->get();
        $unreadAnnouncements = \App\Models\Announcement::visibleTo($user)->unreadBy($user)->count();

        $recent_attempts = QuizAttempt::where('user_id', $user->id)->with('quiz')->latest()->take(5)->get();

        // Next live classes (Phase 13.2)
        $liveClasses = \App\Models\LiveClass::whereIn('course_id', \App\Models\Enrollment::where('user_id', $user->id)->whereIn('status', ['active', 'completed'])->select('course_id'))
            ->upcoming()->with('course:id,title')->orderBy('starts_at')->limit(5)->get()
            ->reject->hasEnded()->take(2)->values();

        // Gamification card (Phase 13.1)
        $gamification = null;
        $game = app(\App\Services\GamificationService::class);
        if ($game->participates($user)) {
            $settings = $game->settings($user->organization);
            $gamification = [
                'level' => $game->level((int) $user->points, $settings),
                'points' => (int) $user->points,
                'streak' => $game->currentStreak($user),
                'badges' => $user->badges()->orderByPivot('awarded_at', 'desc')->limit(4)->get(),
                'badge_count' => $user->badges()->count(),
                'rank' => $settings['show_leaderboard'] ? $game->rankOf($user, 'week') : null,
                'show_leaderboard' => (bool) $settings['show_leaderboard'],
            ];
        }

        $recommendations = app(\App\Ai\CourseRecommender::class)->forStudent($user);

        return view('student.dashboard', compact(
            'recommendations', 'stats', 'enrollments', 'upcoming_quizzes', 'upcoming_assignments', 'recent_activity', 'certificates', 'recent_attempts', 'user', 'announcements', 'unreadAnnouncements', 'gamification', 'liveClasses'
        ));
    }
}
