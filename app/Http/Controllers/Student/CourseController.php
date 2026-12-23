<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\ProgressService;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    public function __construct(private ProgressService $progress)
    {
    }

    /** Course catalog: every published course in the student's organization. */
    public function catalog(Request $request)
    {
        $user = auth()->user();

        $courses = Course::where('organization_id', $user->organization_id)
            ->where('status', 'published')
            ->with('teacher')
            ->withCount(['lessons', 'enrollments'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . $request->q . '%';
                $q->where(fn ($w) => $w->where('title', 'like', $term)->orWhere('description', 'like', $term));
            })
            ->when($request->filled('level'), fn ($q) => $q->where('level', $request->level))
            ->orderBy('title')
            ->paginate(12)
            ->withQueryString();

        $enrollments = Enrollment::where('user_id', $user->id)
            ->whereIn('course_id', $courses->pluck('id'))
            ->get()
            ->keyBy('course_id');

        $recommendations = $request->filled('q') || $request->filled('level') || $courses->currentPage() > 1
            ? collect()
            : app(\App\Ai\CourseRecommender::class)->forStudent($user);

        return view('student.courses.catalog', compact('courses', 'enrollments', 'recommendations'));
    }

    /** Courses the student is enrolled in. */
    public function mine(Request $request)
    {
        $filter = $request->input('status', 'active');

        $enrollments = Enrollment::where('user_id', auth()->id())
            ->with(['course.teacher', 'lastLesson'])
            ->whereHas('course')
            ->when($filter !== 'all', fn ($q) => $q->where('status', $filter))
            ->latest('last_accessed_at')
            ->latest('enrolled_at')
            ->get();

        $counts = Enrollment::where('user_id', auth()->id())->whereHas('course')
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('student.courses.mine', compact('enrollments', 'counts', 'filter'));
    }

    /** Course detail page: description, outline, enroll / continue. */
    public function show(Course $course)
    {
        $user = auth()->user();
        abort_unless($this->progress->canViewCourse($user, $course), 404);

        $course->load(['teacher', 'organization']);
        $enrollment = $this->progress->enrollmentFor($user, $course);
        $items = $this->progress->items($course);
        $status = $enrollment ? $this->progress->itemStatus($user, $course, $items) : [];

        if ($enrollment?->grantsAccess()) {
            $this->progress->recalculate($enrollment); // course content may have changed
            $enrollment->refresh();
        }

        return view('student.courses.show', [
            'course' => $course,
            'enrollment' => $enrollment,
            'items' => $items,
            'status' => $status,
            'canEnroll' => $this->progress->canSelfEnroll($user, $course),
            'buy' => $this->buyOptions($user, $course),
            'resume' => $enrollment?->grantsAccess() ? $this->progress->resumeTarget($enrollment) : null,
            'totalMinutes' => $items->where('type', 'lesson')->sum(fn ($i) => (int) $i['model']->duration_minutes),
            'certificate' => $enrollment ? $user->certificates()->where('course_id', $course->id)->first() : null,
            'announcements' => $enrollment?->grantsAccess()
                ? \App\Models\Announcement::where('course_id', $course->id)->where('audience', 'course')->active()->with(['author', 'course'])->ordered()->take(5)->get()
                : collect(),
            'teacherMessageUrl' => $enrollment?->grantsAccess() && $course->teacher
                ? route('messages.create', ['to' => $course->teacher_id, 'course' => $course->id])
                : null,
        ]);
    }

    public function enroll(Course $course)
    {
        $user = auth()->user();
        $check = $this->progress->canSelfEnroll($user, $course);

        if (! $check['ok']) {
            return back()->with('error', $check['reason']);
        }

        $enrollment = $this->progress->enroll($user, $course);
        $target = $this->progress->resumeTarget($enrollment);

        return redirect($target ? $this->itemUrl($course, $target) : route('student.courses.show', $course))
            ->with('success', "You're enrolled in {$course->title}. Enjoy the course!");
    }

    public function unenroll(Course $course)
    {
        $enrollment = $this->progress->enrollmentFor(auth()->user(), $course);
        abort_unless($enrollment && $enrollment->grantsAccess(), 404);

        $this->progress->unenroll($enrollment);

        return redirect()->route('student.courses.mine')
            ->with('success', "You left {$course->title}. Your progress is kept if you enroll again.");
    }

    /** "Continue" button: open where the student left off. */
    public function resume(Course $course)
    {
        $enrollment = $this->progress->enrollmentFor(auth()->user(), $course);

        if (! $enrollment?->grantsAccess()) {
            return redirect()->route('student.courses.show', $course);
        }

        $target = $this->progress->resumeTarget($enrollment);

        return $target
            ? redirect($this->itemUrl($course, $target))
            : redirect()->route('student.courses.show', $course)->with('error', 'This course has no lessons yet.');
    }

    /** Lesson player. */
    public function lesson(Course $course, Lesson $lesson)
    {
        $user = auth()->user();
        $lesson->load(['chapter', 'quiz.questions', 'assignment']);
        abort_unless($lesson->chapter->course_id === $course->id, 404);

        if (! $this->progress->canAccessLesson($user, $lesson)) {
            return redirect()->route('student.courses.show', $course)
                ->with('error', 'Enroll in the course to open this lesson.');
        }

        $this->progress->recordView($user, $lesson);

        return view('student.courses.player', $this->playerData($course, 'lesson-' . $lesson->id) + [
            'lesson' => $lesson,
            'quiz' => $lesson->quiz,
            'completesByQuiz' => $this->progress->completesByQuiz($lesson),
            'completesByAssignment' => $this->progress->completesByAssignment($lesson),
            'submission' => $lesson->assignment?->submissions()->with('grader')->where('user_id', $user->id)->first(),
        ]);
    }

    /** Course-level quiz (e.g. final exam) inside the player. */
    public function quiz(Course $course, Quiz $quiz)
    {
        $user = auth()->user();
        abort_unless($quiz->course_id === $course->id && is_null($quiz->lesson_id), 404);

        if (! $this->progress->canAccessQuiz($user, $quiz)) {
            return redirect()->route('student.courses.show', $course)
                ->with('error', 'Enroll in the course to take this quiz.');
        }

        return view('student.courses.player', $this->playerData($course, 'quiz-' . $quiz->id) + [
            'lesson' => null,
            'quiz' => $quiz->load('questions'),
            'completesByQuiz' => true,
        ]);
    }

    public function complete(Course $course, Lesson $lesson)
    {
        $user = auth()->user();
        abort_unless($lesson->chapter && $lesson->chapter->course_id === $course->id, 404);

        if ($this->progress->completesByQuiz($lesson)) {
            return back()->with('error', 'Pass the quiz to complete this lesson.');
        }

        if ($this->progress->completesByAssignment($lesson)) {
            return back()->with('error', 'This lesson is completed when your teacher grades your assignment.');
        }

        $before = $this->progress->enrollmentFor($user, $course)?->status;
        $enrollment = $this->progress->markComplete($user, $lesson);
        abort_unless($enrollment, 403);

        if ($before !== 'completed' && $enrollment->status === 'completed') {
            return redirect()->route('student.courses.show', $course)
                ->with('success', "Congratulations! You completed {$course->title}." . (config('lms.certificates.enabled', true) ? ' Your certificate is ready.' : ''));
        }

        // Go on to the next item.
        $items = $this->progress->items($course);
        $index = $items->search(fn ($i) => $i['key'] === 'lesson-' . $lesson->id);
        $next = $index !== false ? $items->get($index + 1) : null;

        return redirect($next ? $this->itemUrl($course, $next) : route('student.courses.show', $course))
            ->with('success', 'Lesson marked as complete.');
    }

    public function incomplete(Course $course, Lesson $lesson)
    {
        abort_unless($lesson->chapter && $lesson->chapter->course_id === $course->id, 404);

        // Quiz and assignment lessons follow their result; students can't untick them.
        if ($this->progress->completesAutomatically($lesson)) {
            return back()->with('error', 'This lesson follows your quiz or assignment result.');
        }

        $this->progress->markIncomplete(auth()->user(), $lesson);

        return back()->with('success', 'Lesson marked as not complete.');
    }

    /** Time-on-lesson heartbeat (sent every 30s while the lesson tab is visible). */
    public function heartbeat(Request $request, Course $course, Lesson $lesson)
    {
        abort_unless($lesson->chapter && $lesson->chapter->course_id === $course->id, 404);

        $this->progress->addTime(auth()->user(), $lesson, (int) $request->input('seconds', 30));

        return response()->noContent();
    }

    /* ==================== HELPERS ==================== */

    private function playerData(Course $course, string $currentKey): array
    {
        $user = auth()->user();
        $enrollment = $this->progress->enrollmentFor($user, $course);
        $items = $this->progress->items($course);
        $status = $this->progress->itemStatus($user, $course, $items);
        $index = $items->search(fn ($i) => $i['key'] === $currentKey);

        $quizIds = $items->map(fn ($i) => $i['type'] === 'quiz' ? $i['model']->id : $i['model']->quiz?->id)->filter()->values();
        $attempts = QuizAttempt::where('user_id', $user->id)->whereIn('quiz_id', $quizIds)
            ->whereIn('status', ['completed', 'graded', 'in_progress'])
            ->latest('id')->get()->groupBy('quiz_id');

        return [
            'course' => $course->load('teacher'),
            'enrollment' => $enrollment,
            'items' => $items,
            'status' => $status,
            'currentKey' => $currentKey,
            'previous' => $index !== false && $index > 0 ? $items[$index - 1] : null,
            'next' => $index !== false ? $items->get($index + 1) : null,
            'position' => $index === false ? null : $index + 1,
            'attemptsByQuiz' => $attempts,
            'isPreview' => ! $enrollment?->grantsAccess(),
        ];
    }

    public static function itemUrl(Course $course, array $item): string
    {
        return $item['type'] === 'lesson'
            ? route('student.courses.lesson', [$course, $item['model']])
            : route('student.courses.quiz', [$course, $item['model']]);
    }

    /** Ways to get a paid course: an active plan, buying it, or plans that include it (Phase 13.3). */
    private function buyOptions($user, Course $course): array
    {
        if ($course->isFree()) {
            return ['plan' => null, 'can_pay' => false, 'plans' => collect()];
        }

        return [
            'plan' => $user->activeSubscriptionFor($course),
            'can_pay' => (bool) \App\Payments\GatewayFactory::for($user->organization),
            'plans' => \App\Models\SubscriptionPlan::where('organization_id', $course->organization_id)->where('is_active', true)
                ->where(fn ($q) => $q->where('access', 'all')->orWhereHas('courses', fn ($c) => $c->whereKey($course->id)))
                ->orderBy('price')->get(),
        ];
    }
}
