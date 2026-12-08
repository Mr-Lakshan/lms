<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $courseIds = Course::manageableBy($user)->pluck('id');

        $courses = Course::whereIn('id', $courseIds)
            ->withCount([
                'chapters',
                'lessons',
                'enrollments as students_count' => fn ($q) => $q->whereIn('status', ['active', 'completed']),
                'enrollments as completed_count' => fn ($q) => $q->where('status', 'completed'),
            ])
            ->withAvg(['enrollments as average_progress' => fn ($q) => $q->whereIn('status', ['active', 'completed'])], 'progress_percentage')
            ->orderByRaw("CASE status WHEN 'published' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")
            ->latest('updated_at')
            ->get();

        $enrollments = Enrollment::whereIn('course_id', $courseIds)->whereIn('status', ['active', 'completed']);
        $students = (clone $enrollments)->count();
        $completed = (clone $enrollments)->where('status', 'completed')->count();
        $graded = QuizAttempt::whereHas('quiz', fn ($q) => $q->whereIn('course_id', $courseIds))->where('status', 'graded');
        $gradedCount = (clone $graded)->count();

        $stats = [
            'total_courses' => $courses->count(),
            'published_courses' => $courses->where('status', 'published')->count(),
            'draft_courses' => $courses->where('status', 'draft')->count(),
            'students' => $students,
            'unique_students' => (clone $enrollments)->distinct('user_id')->count('user_id'),
            'completion_rate' => $students ? round($completed / $students * 100, 1) : 0,
            'pending_grading' => QuizAttempt::whereHas('quiz', fn ($q) => $q->whereIn('course_id', $courseIds))->pendingReview()->count()
                + AssignmentSubmission::whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds))->where('status', 'submitted')->count(),
            'average_score' => round((float) (clone $graded)->avg('percentage'), 1),
            'pass_rate' => $gradedCount ? round((clone $graded)->where('passed', true)->count() / $gradedCount * 100, 1) : 0,
        ];

        $recent_enrollments = Enrollment::whereIn('course_id', $courseIds)
            ->with(['user', 'course'])
            ->latest('enrolled_at')
            ->take(6)
            ->get();

        // Quiz attempts and assignment submissions waiting for grading, oldest first.
        $pending_attempts = QuizAttempt::whereHas('quiz', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->pendingReview()
            ->with(['user', 'quiz'])
            ->oldest('completed_at')
            ->take(6)
            ->get()
            ->map(fn ($a) => [
                'name' => $a->user?->name ?? 'Deleted user',
                'title' => $a->quiz?->title,
                'type' => 'Quiz',
                'late' => false,
                'when' => $a->completed_at,
                'url' => route('admin.grading.show', $a),
            ])
            ->concat(AssignmentSubmission::whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds))
                ->where('status', 'submitted')
                ->with(['user', 'assignment'])
                ->oldest('submitted_at')
                ->take(6)
                ->get()
                ->map(fn ($s) => [
                    'name' => $s->user?->name ?? 'Deleted user',
                    'title' => $s->assignment?->title,
                    'type' => 'Assignment',
                    'late' => $s->is_late,
                    'when' => $s->submitted_at,
                    'url' => route('admin.assignments.submissions.show', $s),
                ]))
            ->sortBy(fn ($i) => $i['when']?->timestamp ?? 0)
            ->take(6)
            ->values();

        // Students who may need help: active, and inactive for 7+ days or never started.
        $needs_attention = Enrollment::whereIn('course_id', $courseIds)
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('last_accessed_at')->orWhere('last_accessed_at', '<', now()->subDays(7)))
            ->where('enrolled_at', '<', now()->subDays(2))
            ->with(['user', 'course'])
            ->orderBy('last_accessed_at')
            ->take(6)
            ->get();

        // Student performance: average graded quiz score per student across my courses.
        $top_students = User::query()
            ->join('quiz_attempts', 'quiz_attempts.user_id', '=', 'users.id')
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->whereIn('quizzes.course_id', $courseIds)
            ->where('quiz_attempts.status', 'graded')
            ->where('users.role', 'student')
            ->groupBy('users.id', 'users.name', 'users.email')
            ->select(
                'users.id', 'users.name', 'users.email',
                DB::raw('COUNT(quiz_attempts.id) as attempts_count'),
                DB::raw('AVG(quiz_attempts.percentage) as avg_score')
            )
            ->orderByDesc('avg_score')
            ->take(5)
            ->get();

        $announcements = \App\Models\Announcement::visibleTo($user)
            ->with(['course', 'author', 'reads' => fn ($r) => $r->where('user_id', $user->id)])
            ->ordered()->take(3)->get();
        $unreadAnnouncements = \App\Models\Announcement::visibleTo($user)->unreadBy($user)->count();

        return view('teacher.dashboard', compact(
            'announcements', 'unreadAnnouncements',
            'user', 'stats', 'courses', 'recent_enrollments', 'pending_attempts', 'needs_attention', 'top_students'
        ));
    }
}
