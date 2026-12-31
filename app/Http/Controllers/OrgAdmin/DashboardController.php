<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $organization = auth()->user()->organization;
        $orgId = $organization->id;

        $users = $organization->users();
        $courses = Course::where('organization_id', $orgId);
        $attempts = QuizAttempt::forOrganization($orgId)->submitted();
        $graded = QuizAttempt::forOrganization($orgId)->where('status', 'graded');

        // Phase 14.2: cached per organization; refreshed automatically when the data changes.
        $stats = \App\Support\OrgCache::remember($orgId, 'dashboard.stats', function () use ($users, $courses, $attempts, $graded, $orgId) {
        $gradedCount = (clone $graded)->count();
        // Users by role and status in one query.
        $people = (clone $users)->toBase()->selectRaw('role, is_active, COUNT(*) as n')->groupBy('role', 'is_active')->get();
        $count = fn (callable $filter) => (int) $people->filter($filter)->sum('n');

        return [
            'total_users' => $count(fn () => true),
            'total_admins' => $count(fn ($r) => $r->role === 'org_admin'),
            'total_teachers' => $count(fn ($r) => $r->role === 'teacher'),
            'total_students' => $count(fn ($r) => $r->role === 'student'),
            'active_users' => $count(fn ($r) => (bool) $r->is_active),
            'inactive_users' => $count(fn ($r) => ! $r->is_active),

            'total_courses' => (clone $courses)->count(),
            'published_courses' => (clone $courses)->where('status', 'published')->count(),
            'draft_courses' => (clone $courses)->where('status', 'draft')->count(),

            'total_enrollments' => Enrollment::forOrganization($orgId)->count(),
            'active_enrollments' => Enrollment::forOrganization($orgId)->where('status', 'active')->count(),
            'completed_enrollments' => Enrollment::forOrganization($orgId)->where('status', 'completed')->count(),

            'quiz_attempts' => (clone $attempts)->count(),
            'average_score' => round((float) (clone $graded)->avg('percentage'), 1),
            'pass_rate' => $gradedCount ? round((clone $graded)->where('passed', true)->count() / $gradedCount * 100, 1) : 0,
            'pending_grading' => QuizAttempt::forOrganization($orgId)->pendingReview()->count(),
        ];
        });

        $recent_users = $organization->users()->latest()->take(5)->get();

        $recent_courses = Course::where('organization_id', $orgId)
            ->with('teacher')
            ->withCount(['chapters', 'enrollments'])
            ->latest()
            ->take(5)
            ->get();

        $recent_enrollments = Enrollment::forOrganization($orgId)
            ->with(['user', 'course'])
            ->latest('enrolled_at')
            ->take(5)
            ->get();

        // Student performance: best average quiz score among students with graded attempts.
        $top_students = \App\Support\OrgCache::remember($orgId, 'dashboard.top_students', fn () => User::query()
            ->where('users.organization_id', $orgId)
            ->where('users.role', 'student')
            ->join('quiz_attempts', 'quiz_attempts.user_id', '=', 'users.id')
            ->where('quiz_attempts.status', 'graded')
            ->groupBy('users.id', 'users.name', 'users.email')
            ->select(
                'users.id',
                'users.name',
                'users.email',
                DB::raw('COUNT(quiz_attempts.id) as attempts_count'),
                DB::raw('AVG(quiz_attempts.percentage) as avg_score'),
                DB::raw('SUM(CASE WHEN quiz_attempts.passed = 1 THEN 1 ELSE 0 END) as passed_count')
            )
            ->orderByDesc('avg_score')
            ->take(5)
            ->get());

        $pending_attempts = QuizAttempt::forOrganization($orgId)
            ->pendingReview()
            ->with(['user', 'quiz'])
            ->oldest('completed_at')
            ->take(5)
            ->get();

        $me = Auth::user();
        $announcements = \App\Models\Announcement::visibleTo($me)
            ->with(['course', 'author', 'reads' => fn ($r) => $r->where('user_id', $me->id)])
            ->ordered()->take(3)->get();
        $unreadAnnouncements = \App\Models\Announcement::visibleTo($me)->unreadBy($me)->count();

        return view('orgadmin.dashboard', compact(
            'announcements', 'unreadAnnouncements',
            'stats',
            'recent_users',
            'recent_courses',
            'recent_enrollments',
            'top_students',
            'pending_attempts',
            'organization'
        ));
    }
}
