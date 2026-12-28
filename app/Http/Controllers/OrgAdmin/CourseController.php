<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use App\Models\Certificate;
use App\Models\LessonProgress;
use App\Services\CertificateService;
use App\Services\CourseDuplicator;
use App\Services\ProgressService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CourseController extends Controller
{
    public function duplicate(Course $course, CourseDuplicator $duplicator)
    {
        $this->authorizeCourse($course);

        $copy = $duplicator->duplicate($course);

        return redirect()->route('admin.courses.content', $copy)
            ->with('success', "Course duplicated. You're now editing \"{$copy->title}\" (draft).");
    }

    /**
     * Enrolled students + form to enroll more.
     */
    public function students(Request $request, Course $course)
    {
        $this->authorizeCourse($course);

        $enrollments = $course->enrollments()
            ->with('user')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest('enrolled_at')
            ->paginate(25)
            ->withQueryString();

        $enrolledIds = $course->enrollments()->where('status', '!=', 'dropped')->pluck('user_id');

        $available = User::where('organization_id', $course->organization_id)
            ->where('role', 'student')
            ->whereNotIn('id', $enrolledIds)
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . $request->q . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'name', 'email', 'is_active']);

        // Progress details for the students on this page.
        $userIds = $enrollments->pluck('user_id');
        $lessonIds = $course->lessons()->pluck('lessons.id');
        $lessonStats = LessonProgress::whereIn('user_id', $userIds)
            ->whereIn('lesson_id', $lessonIds)
            ->selectRaw('user_id, SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) as done, SUM(time_spent_seconds) as seconds')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');
        $certificates = Certificate::where('course_id', $course->id)->whereIn('user_id', $userIds)->get()->keyBy('user_id');

        $counts = $course->enrollments()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $stats = self::courseStats($course);
        $canEnroll = auth()->user()->hasPermission('students.enroll');
        // Show the "Paid" column for paid courses, or when someone was charged before the course went free.
        $showPaid = (float) $course->price > 0 || $course->enrollments()->where('amount_paid', '>', 0)->exists();
        $canEditAmount = auth()->user()->isOrgAdmin();

        return view('orgadmin.courses.students', compact('course', 'enrollments', 'available', 'counts', 'lessonStats', 'certificates', 'stats', 'canEnroll', 'showPaid', 'canEditAmount'));
    }

    public function enroll(Request $request, Course $course, ProgressService $progress)
    {
        $this->authorizeCourse($course);

        $validated = $request->validate([
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => [
                'integer',
                Rule::exists('users', 'id')
                    ->where('organization_id', $course->organization_id)
                    ->where('role', 'student'),
            ],
        ], [
            'user_ids.required' => 'Select at least one student to enroll.',
        ]);

        // Students who left the course can be enrolled again (their progress comes back).
        $already = $course->enrollments()->where('status', '!=', 'dropped')->pluck('user_id')->all();
        $toAdd = array_values(array_diff(array_map('intval', $validated['user_ids']), $already));

        if ($course->max_students) {
            $activeSeats = $course->enrollments()->where('status', '!=', 'dropped')->count();
            $free = max(0, $course->max_students - $activeSeats);

            if (count($toAdd) > $free) {
                return back()->withErrors([
                    'user_ids' => "This course allows {$course->max_students} students; only {$free} " . str('seat')->plural($free) . ' left.',
                ]);
            }
        }

        $added = \App\Models\User::whereIn('id', $toAdd)->get();
        foreach ($added as $student) {
            $progress->enroll($student, $course, auth()->user());
            $student->notify(new \App\Notifications\EnrolledNotification($course));
        }
        if ($added->isNotEmpty()) {
            \App\Support\ActivityLog::record('enrollment.added', $course, 'Enrolled ' . $added->pluck('name')->take(5)->implode(', ')
                . ($added->count() > 5 ? ' and ' . ($added->count() - 5) . ' more' : '') . " in \"{$course->title}\"", ['count' => $added->count()]);
        }

        return back()->with('success', count($toAdd) . ' ' . str('student')->plural(count($toAdd)) . ' enrolled.');
    }

    public function updateEnrollment(Request $request, Course $course, Enrollment $enrollment, CertificateService $certificates)
    {
        $this->authorizeCourse($course);
        abort_unless($enrollment->course_id === $course->id, 404);

        $validated = $request->validate([
            'status' => ['required_without:amount_paid', Rule::in(Enrollment::STATUSES)],
            'amount_paid' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        // Amount charged for this student (discounts, scholarships). Feeds revenue reports. Admins only.
        if ($request->has('amount_paid')) {
            abort_unless(auth()->user()->isOrgAdmin(), 403, 'Only administrators can change the amount paid.');
            $enrollment->update(['amount_paid' => round((float) ($validated['amount_paid'] ?? 0), 2)]);
            \App\Support\ActivityLog::record('enrollment.changed', $course, 'Set amount paid for ' . ($enrollment->user?->name ?? 'a student') . " in \"{$course->title}\" to " . $enrollment->amount_paid);
        }

        if (empty($validated['status'])) {
            return back()->with('success', 'Amount updated.');
        }

        \App\Support\ActivityLog::record('enrollment.changed', $course, 'Changed ' . ($enrollment->user?->name ?? 'a student') . "'s enrollment in \"{$course->title}\" to {$validated['status']}");
        $enrollment->update([
            'status' => $validated['status'],
            'completed_at' => $validated['status'] === 'completed' ? ($enrollment->completed_at ?? now()) : null,
        ]);

        // Marking a student as completed by hand also issues their certificate.
        if ($validated['status'] === 'completed' && config('lms.certificates.enabled', true)) {
            $certificates->issue($enrollment->fresh());
        }

        return back()->with('success', 'Enrollment updated.');
    }

    public function unenroll(Course $course, Enrollment $enrollment)
    {
        $this->authorizeCourse($course);
        abort_unless($enrollment->course_id === $course->id, 404);

        $name = $enrollment->user->name ?? 'Student';
        $enrollment->delete();
        \App\Support\ActivityLog::record('enrollment.removed', $course, "Removed {$name} from \"{$course->title}\"");

        return back()->with('success', "{$name} was removed from the course.");
    }

    /**
     * Preview a lesson the way a student will see it.
     */
    public function previewLesson(Lesson $lesson)
    {
        $lesson->load(['chapter.course', 'chapter.lessons', 'quiz.questions']);
        $course = $lesson->chapter->course;
        $this->authorizeCourse($course);

        // Previous / next lesson across the whole course, in order.
        $sequence = $course->chapters()->with('lessons')->get()->flatMap->lessons->values();
        $index = $sequence->search(fn ($l) => $l->id === $lesson->id);

        return view('orgadmin.lessons.preview', [
            'lesson' => $lesson,
            'course' => $course,
            'previous' => $index > 0 ? $sequence[$index - 1] : null,
            'next' => $index !== false && $index < $sequence->count() - 1 ? $sequence[$index + 1] : null,
            'position' => $index === false ? null : $index + 1,
            'total' => $sequence->count(),
        ]);
    }

    private function authorizeCourse(Course $course): void
    {
        abort_unless($course->isManageableBy(auth()->user()), 403, 'Unauthorized action.');
    }

    /**
     * Completion numbers and per-quiz results for a course.
     */
    public static function courseStats(Course $course): array
    {
        $byStatus = $course->enrollments()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $active = (int) ($byStatus['active'] ?? 0);
        $completed = (int) ($byStatus['completed'] ?? 0);
        $current = $active + $completed;

        $quizzes = \App\Models\Quiz::where('course_id', $course->id)
            ->with('lesson:id,title')
            ->withCount('questions')
            ->orderByRaw('lesson_id IS NULL')
            ->orderBy('id')
            ->get()
            ->map(function ($quiz) {
                $graded = \App\Models\QuizAttempt::where('quiz_id', $quiz->id)->where('status', 'graded');
                $gradedCount = (clone $graded)->count();

                return [
                    'quiz' => $quiz,
                    'attempts' => \App\Models\QuizAttempt::where('quiz_id', $quiz->id)->submitted()->count(),
                    'students' => \App\Models\QuizAttempt::where('quiz_id', $quiz->id)->submitted()->distinct('user_id')->count('user_id'),
                    'average' => round((float) (clone $graded)->avg('percentage'), 1),
                    'pass_rate' => $gradedCount ? round((clone $graded)->where('passed', true)->count() / $gradedCount * 100, 1) : null,
                    'pending' => \App\Models\QuizAttempt::where('quiz_id', $quiz->id)->pendingReview()->count(),
                ];
            });

        return [
            'enrolled' => $current,
            'active' => $active,
            'completed' => $completed,
            'dropped' => (int) ($byStatus['dropped'] ?? 0),
            'completion_rate' => $current ? round($completed / $current * 100, 1) : 0,
            'average_progress' => round((float) $course->enrollments()->whereIn('status', ['active', 'completed'])->avg('progress_percentage'), 1),
            'quizzes' => $quizzes,
            'assignments' => \App\Models\Assignment::where('course_id', $course->id)
                ->with('lesson:id,title')
                ->orderBy('due_at')
                ->get()
                ->map(fn ($assignment) => ['assignment' => $assignment] + app(\App\Services\AssignmentService::class)->stats($assignment->setRelation('course', $course))),
        ];
    }

    /**
     * One student's progress in a course: every lesson, time spent and quiz results.
     */
    public function studentProgress(Course $course, \App\Models\User $user, ProgressService $progress)
    {
        $this->authorizeCourse($course);

        $enrollment = $course->enrollments()->where('user_id', $user->id)->firstOrFail();
        $progress->recalculate($enrollment);
        $enrollment->refresh();

        $items = $progress->items($course);
        $status = $progress->itemStatus($user, $course, $items);
        $lessonRows = LessonProgress::where('user_id', $user->id)
            ->whereIn('lesson_id', $course->lessons()->pluck('lessons.id'))
            ->get()
            ->keyBy('lesson_id');

        $attempts = \App\Models\QuizAttempt::where('user_id', $user->id)
            ->whereHas('quiz', fn ($q) => $q->where('course_id', $course->id))
            ->with('quiz')
            ->latest('started_at')
            ->get();

        return view('orgadmin.courses.student-progress', [
            'course' => $course,
            'student' => $user,
            'enrollment' => $enrollment,
            'items' => $items,
            'status' => $status,
            'lessonRows' => $lessonRows,
            'attempts' => $attempts,
            'submissions' => \App\Models\AssignmentSubmission::where('user_id', $user->id)
                ->whereHas('assignment', fn ($q) => $q->where('course_id', $course->id))
                ->with('assignment')
                ->latest('submitted_at')
                ->get(),
            'timeSpent' => ProgressService::formatDuration($progress->timeSpent($user, $course)),
            'certificate' => Certificate::where('user_id', $user->id)->where('course_id', $course->id)->first(),
        ]);
    }
}
