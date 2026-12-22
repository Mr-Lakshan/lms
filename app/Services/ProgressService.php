<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Enrollment, access and progress rules for students.
 *
 * A course is made of "learning items":
 *   - every published lesson in a published chapter, and
 *   - every published course-level quiz (e.g. a final exam).
 * A lesson is complete when the student marks it complete, except quiz lessons
 * with a published quiz (complete when the quiz is passed) and assignment lessons
 * with a published assignment (complete when the teacher grades it as passed).
 * A course-level quiz is complete when it is passed.
 * When every item is complete the enrollment is completed and a certificate is issued.
 */
class ProgressService
{
    public function __construct(private CertificateService $certificates)
    {
    }

    /* ==================== ENROLLMENT ==================== */

    public function enrollmentFor(?User $user, Course $course): ?Enrollment
    {
        if (! $user) {
            return null;
        }

        return Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->first();
    }

    /**
     * Can this student enroll themselves?
     *
     * @return array{ok: bool, reason: ?string}
     */
    public function canSelfEnroll(User $user, Course $course): array
    {
        $existing = $this->enrollmentFor($user, $course);

        return match (true) {
            ! config('lms.enrollment.self_enroll', true) => ['ok' => false, 'reason' => 'Ask your administrator to enroll you in this course.'],
            ! $user->isStudent() => ['ok' => false, 'reason' => 'Only students can enroll in courses.'],
            $course->organization_id !== $user->organization_id => ['ok' => false, 'reason' => 'This course is not available to you.'],
            ! $course->isPublished() => ['ok' => false, 'reason' => 'This course is not open for enrollment.'],
            $existing && $existing->grantsAccess() => ['ok' => false, 'reason' => 'You are already enrolled in this course.'],
            // Paid courses: buy it, or join through a plan (see PaymentService). Someone who paid and left may rejoin.
            ! $course->isFree() && ! ($existing?->payment?->isPaid()) => ['ok' => false, 'paid' => true, 'reason' => 'This is a paid course.'],
            $course->isFull() => ['ok' => false, 'reason' => 'This course is full.'],
            default => ['ok' => true, 'reason' => null],
        };
    }

    /** Enroll (or re-activate a dropped enrollment). Keeps earlier lesson progress. */
    public function enroll(User $user, Course $course, ?User $enrolledBy = null): Enrollment
    {
        $enrollment = Enrollment::firstOrNew(['user_id' => $user->id, 'course_id' => $course->id]);

        if (! $enrollment->exists || $enrollment->status === 'dropped') {
            // Charge the course price once; coming back after dropping keeps the original amount.
            if (! $enrollment->exists) {
                $enrollment->amount_paid = max(0, (float) $course->price);
            }

            $enrollment->fill([
                'status' => 'active',
                'enrolled_by' => $enrolledBy?->id,
                'enrolled_at' => $enrollment->enrolled_at ?? now(),
                'completed_at' => null,
            ])->save();

            // Re-attach progress kept from an earlier enrollment.
            LessonProgress::where('user_id', $user->id)
                ->whereIn('lesson_id', $course->lessons()->pluck('lessons.id'))
                ->update(['enrollment_id' => $enrollment->id]);

            $this->recalculate($enrollment);
        }

        return $enrollment->fresh();
    }

    /** Student leaves the course. Progress is kept in case they come back. */
    public function unenroll(Enrollment $enrollment): void
    {
        $enrollment->update(['status' => 'dropped']);
    }

    /* ==================== ACCESS ==================== */

    /** Org admins / teachers of the org may open everything (for previewing). */
    public function isStaffFor(User $user, Course $course): bool
    {
        return $user->isSuperAdmin()
            || (in_array($user->role, ['org_admin', 'teacher'], true) && $user->organization_id === $course->organization_id);
    }

    public function canViewCourse(User $user, Course $course): bool
    {
        if ($this->isStaffFor($user, $course)) {
            return true;
        }

        return $user->organization_id === $course->organization_id
            && ($course->isPublished() || (bool) $this->enrollmentFor($user, $course)?->grantsAccess());
    }

    public function canAccessLesson(User $user, Lesson $lesson): bool
    {
        $lesson->loadMissing('chapter.course');
        $course = $lesson->chapter->course;

        if ($this->isStaffFor($user, $course)) {
            return true;
        }

        if ($user->organization_id !== $course->organization_id || ! $lesson->is_published || ! $lesson->chapter->is_published) {
            return false;
        }

        if ($this->enrollmentFor($user, $course)?->grantsAccess()) {
            return true;
        }

        // Free preview lessons of a published course are open to everyone in the organization.
        return $lesson->is_free && $course->isPublished();
    }

    public function canAccessQuiz(User $user, Quiz $quiz): bool
    {
        $course = $quiz->resolveCourse();
        if (! $course) {
            return false;
        }

        if ($this->isStaffFor($user, $course)) {
            return true;
        }

        if (! $quiz->is_published) {
            return false;
        }

        if ($quiz->lesson_id) {
            return $this->canAccessLesson($user, $quiz->lesson);
        }

        return $user->organization_id === $course->organization_id
            && (bool) $this->enrollmentFor($user, $course)?->grantsAccess();
    }

    /* ==================== COURSE STRUCTURE ==================== */

    /**
     * Ordered learning items for a course.
     *
     * @return Collection<int, array{key:string, type:string, model:Lesson|Quiz, chapter:?\App\Models\Chapter}>
     */
    public function items(Course $course): Collection
    {
        $items = collect();

        // Keep the published-only filter on lessons (a plain with('lessons.quiz') would drop it).
        $chapters = $course->publishedChapters()
            ->with(['lessons' => fn ($q) => $q->where('is_published', true)->orderBy('order')->with(['quiz', 'assignment'])])
            ->get();
        foreach ($chapters as $chapter) {
            foreach ($chapter->lessons as $lesson) {
                $items->push(['key' => 'lesson-' . $lesson->id, 'type' => 'lesson', 'model' => $lesson, 'chapter' => $chapter]);
            }
        }

        $courseQuizzes = Quiz::where('course_id', $course->id)
            ->whereNull('lesson_id')
            ->where('is_published', true)
            ->orderBy('id')
            ->get();

        foreach ($courseQuizzes as $quiz) {
            $items->push(['key' => 'quiz-' . $quiz->id, 'type' => 'quiz', 'model' => $quiz, 'chapter' => null]);
        }

        return $items->values();
    }

    /** Lesson completes only by passing its quiz (when it has a published quiz with questions). */
    public function completesByQuiz(Lesson $lesson): bool
    {
        return $lesson->isQuiz() && $lesson->quiz && $lesson->quiz->is_published && $lesson->quiz->questions()->exists();
    }

    /** Lesson completes only when its assignment is graded as passed (when the assignment is published). */
    public function completesByAssignment(Lesson $lesson): bool
    {
        return $lesson->isAssignment() && $lesson->assignment && $lesson->assignment->is_published;
    }

    /** Lessons the student can't tick off themselves. */
    public function completesAutomatically(Lesson $lesson): bool
    {
        return $this->completesByQuiz($lesson) || $this->completesByAssignment($lesson);
    }

    /** @return array<int,int> lesson ids the user has completed in this course */
    public function completedLessonIds(User $user, Course $course): array
    {
        return LessonProgress::where('user_id', $user->id)
            ->whereNotNull('completed_at')
            ->whereIn('lesson_id', $course->lessons()->pluck('lessons.id'))
            ->pluck('lesson_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return array<int,int> quiz ids (any in the course) the user has passed */
    public function passedQuizIds(User $user, Course $course): array
    {
        return QuizAttempt::where('user_id', $user->id)
            ->where('status', 'graded')
            ->where('passed', true)
            ->whereHas('quiz', fn ($q) => $q->where('course_id', $course->id))
            ->distinct()
            ->pluck('quiz_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Status of each item for this user.
     *
     * @return array<string, bool> item key => completed
     */
    public function itemStatus(User $user, Course $course, ?Collection $items = null): array
    {
        $items ??= $this->items($course);
        $completedLessons = array_flip($this->completedLessonIds($user, $course));
        $passedQuizzes = array_flip($this->passedQuizIds($user, $course));

        $status = [];
        foreach ($items as $item) {
            $status[$item['key']] = $item['type'] === 'lesson'
                ? isset($completedLessons[$item['model']->id])
                : isset($passedQuizzes[$item['model']->id]);
        }

        return $status;
    }

    /* ==================== TRACKING ==================== */

    /** Student opened a lesson: remember it for "resume" and start its progress row. */
    public function recordView(User $user, Lesson $lesson): ?LessonProgress
    {
        $lesson->loadMissing('chapter.course');
        $enrollment = $this->enrollmentFor($user, $lesson->chapter->course);

        if (! $enrollment || ! $enrollment->grantsAccess()) {
            return null; // free preview or staff: nothing to track
        }

        $progress = LessonProgress::firstOrNew(['user_id' => $user->id, 'lesson_id' => $lesson->id]);
        $progress->enrollment_id = $enrollment->id;
        $progress->started_at ??= now();
        $progress->last_viewed_at = now();
        $progress->save();

        $enrollment->update(['last_lesson_id' => $lesson->id, 'last_accessed_at' => now()]);

        return $progress;
    }

    /** Add active reading/watching time (sent by the lesson page while it is visible). */
    public function addTime(User $user, Lesson $lesson, int $seconds): void
    {
        $seconds = max(0, min($seconds, 120)); // one heartbeat can't add more than 2 minutes

        LessonProgress::where('user_id', $user->id)
            ->where('lesson_id', $lesson->id)
            ->update([
                'time_spent_seconds' => DB::raw('time_spent_seconds + ' . (int) $seconds),
                'last_viewed_at' => now(),
            ]);
    }

    public function markComplete(User $user, Lesson $lesson): ?Enrollment
    {
        $lesson->loadMissing('chapter.course');
        $enrollment = $this->enrollmentFor($user, $lesson->chapter->course);

        if (! $enrollment || ! $enrollment->grantsAccess()) {
            return null;
        }

        $progress = LessonProgress::firstOrNew(['user_id' => $user->id, 'lesson_id' => $lesson->id]);
        $progress->enrollment_id = $enrollment->id;
        $progress->started_at ??= now();
        $progress->last_viewed_at = now();
        $progress->completed_at ??= now();
        $progress->save();
        $this->gamification()->award($user, 'lesson_completed', $lesson, $lesson->chapter->course_id);

        return $this->recalculate($enrollment);
    }

    public function markIncomplete(User $user, Lesson $lesson): ?Enrollment
    {
        $lesson->loadMissing('chapter.course');
        $enrollment = $this->enrollmentFor($user, $lesson->chapter->course);

        if (! $enrollment) {
            return null;
        }

        LessonProgress::where('user_id', $user->id)->where('lesson_id', $lesson->id)->update(['completed_at' => null]);

        return $this->recalculate($enrollment);
    }

    /** Called whenever an attempt ends up "graded" (auto or manual grading). */
    public function onQuizGraded(QuizAttempt $attempt): void
    {
        if (! $attempt->isGraded() || ! $attempt->passed) {
            return;
        }

        $quiz = $attempt->quiz()->with('lesson.chapter.course', 'course')->first();
        $course = $quiz?->resolveCourse();
        $user = $attempt->user;

        if (! $course || ! $user) {
            return;
        }

        $enrollment = $this->enrollmentFor($user, $course);
        if (! $enrollment || ! $enrollment->grantsAccess()) {
            return;
        }

        // Points: first pass of each quiz, plus a bonus for 100%.
        $this->gamification()->award($user, 'quiz_passed', $quiz, $course->id);
        if ((float) $attempt->percentage >= 100) {
            $this->gamification()->award($user, 'quiz_perfect', $quiz, $course->id);
        }

        if ($quiz->lesson_id) {
            $progress = LessonProgress::firstOrNew(['user_id' => $user->id, 'lesson_id' => $quiz->lesson_id]);
            $progress->enrollment_id = $enrollment->id;
            $progress->started_at ??= $attempt->started_at ?? now();
            $progress->last_viewed_at = now();
            $progress->completed_at ??= now();
            $progress->save();
            if ($quiz->lesson) {
                $this->gamification()->award($user, 'lesson_completed', $quiz->lesson, $course->id);
            }
        }

        $this->recalculate($enrollment);
    }

    /**
     * Called whenever a submission is graded, regraded or returned.
     * Passed → the assignment lesson is complete; otherwise it is not.
     */
    public function onAssignmentGraded(\App\Models\AssignmentSubmission $submission): void
    {
        $assignment = $submission->assignment()->with('lesson.chapter.course')->first();
        $lesson = $assignment?->lesson;
        $user = $submission->user;

        if (! $lesson || ! $user) {
            return;
        }

        $enrollment = $this->enrollmentFor($user, $lesson->chapter->course);
        if (! $enrollment || ! $enrollment->grantsAccess()) {
            return;
        }

        $progress = LessonProgress::firstOrNew(['user_id' => $user->id, 'lesson_id' => $lesson->id]);
        $progress->enrollment_id = $enrollment->id;
        $progress->started_at ??= $submission->submitted_at ?? now();
        $progress->last_viewed_at ??= now();
        $progress->completed_at = $submission->isGraded() && $submission->passed
            ? ($progress->completed_at ?? now())
            : null;
        $progress->save();
        if ($progress->completed_at) {
            $this->gamification()->award($user, 'lesson_completed', $lesson, $lesson->chapter->course_id);
        }

        $this->recalculate($enrollment);
    }

    /**
     * Recompute the percentage; complete the course (and issue the certificate) at 100%.
     */
    public function recalculate(Enrollment $enrollment): Enrollment
    {
        $enrollment->loadMissing('course', 'user');
        $course = $enrollment->course;
        $user = $enrollment->user;

        if (! $course || ! $user) {
            return $enrollment;
        }

        $items = $this->items($course);
        $status = $this->itemStatus($user, $course, $items);

        $total = count($status);
        $done = count(array_filter($status));
        $percentage = $total > 0 ? round($done / $total * 100, 2) : 0;

        $enrollment->progress_percentage = $percentage;

        $justCompleted = false;
        if ($total > 0 && $done === $total && $enrollment->status === 'active') {
            $enrollment->status = 'completed';
            $enrollment->completed_at = now();
            $justCompleted = true;
        }

        $enrollment->save();

        if ($justCompleted) {
            $this->gamification()->award($user, 'course_completed', $course, $course->id);
        }

        if ($enrollment->status === 'completed' && config('lms.certificates.enabled', true)) {
            $this->certificates->issue($enrollment);
        }

        return $enrollment;
    }

    /** Recalculate every active enrollment of a course (e.g. after its content changes). */
    public function recalculateCourse(Course $course): void
    {
        Enrollment::where('course_id', $course->id)
            ->where('status', 'active')
            ->with(['course', 'user'])
            ->chunkById(100, fn ($enrollments) => $enrollments->each(fn ($e) => $this->recalculate($e)));
    }

    /**
     * Where "Continue" should take the student: the last lesson they opened if it is
     * not finished yet, otherwise the first item they haven't completed.
     *
     * @return array{type:string, model:Lesson|Quiz}|null
     */
    public function resumeTarget(Enrollment $enrollment): ?array
    {
        $course = $enrollment->course;
        $items = $this->items($course);

        if ($items->isEmpty()) {
            return null;
        }

        $status = $this->itemStatus($enrollment->user, $course, $items);

        if ($enrollment->last_lesson_id) {
            $last = $items->first(fn ($i) => $i['type'] === 'lesson' && $i['model']->id === (int) $enrollment->last_lesson_id);
            if ($last && ! $status[$last['key']]) {
                return $last;
            }
        }

        return $items->first(fn ($i) => ! $status[$i['key']]) ?? $items->first();
    }

    /** Total seconds a student has spent in a course's lessons. */
    public function timeSpent(User $user, ?Course $course = null): int
    {
        return (int) LessonProgress::where('user_id', $user->id)
            ->when($course, fn ($q) => $q->whereIn('lesson_id', $course->lessons()->pluck('lessons.id')))
            ->sum('time_spent_seconds');
    }

    public static function formatDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds > 0 ? '< 1m' : '0m';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours ? "{$hours}h {$minutes}m" : "{$minutes}m";
    }

    private function gamification(): GamificationService
    {
        return app(GamificationService::class);
    }
}
