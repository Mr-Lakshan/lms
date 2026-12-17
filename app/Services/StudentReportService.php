<?php

namespace App\Services;

use App\Models\AssignmentSubmission;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One student's learning report: progress per course, quiz performance,
 * time spent and certificates.
 *
 * The student sees all their courses. A teacher viewing the report only sees
 * the courses they teach; an org admin sees every course in the organization.
 */
class StudentReportService
{
    private User $student;
    private Collection $courseIds;

    public function for(User $student, ?User $viewer = null): static
    {
        $this->student = $student;

        $enrolled = Enrollment::where('user_id', $student->id)->pluck('course_id');

        $this->courseIds = match (true) {
            $viewer === null || $viewer->id === $student->id => $enrolled,
            $viewer->isOrgAdmin() => Course::where('organization_id', $viewer->organization_id)->whereIn('id', $enrolled)->pluck('id'),
            default => Course::manageableBy($viewer)->whereIn('id', $enrolled)->pluck('id'),
        };

        return $this;
    }

    /** Can this viewer open this student's report at all? */
    public static function canView(User $viewer, User $student): bool
    {
        if ($student->role !== 'student' || $viewer->organization_id !== $student->organization_id) {
            return false;
        }

        if ($viewer->isOrgAdmin()) {
            return true;
        }

        return $viewer->role === 'teacher'
            && Enrollment::where('user_id', $student->id)->whereIn('course_id', Course::manageableBy($viewer)->pluck('id'))->exists();
    }

    public function student(): User
    {
        return $this->student;
    }

    /* ==================== DATA ==================== */

    public function report(): array
    {
        $courses = $this->courses();
        $quizzes = $this->quizzes();
        $attempts = $this->gradedAttempts();
        $active = $courses->where('status', '!=', 'dropped');

        $passedQuizzes = $quizzes->where('passed', true)->count();

        return [
            'summary' => [
                'courses' => $active->count(),
                'completed' => $courses->where('status', 'completed')->count(),
                'in_progress' => $courses->where('status', 'active')->count(),
                'avg_progress' => $active->count() ? round($active->avg('progress'), 1) : 0,
                'seconds' => (int) $courses->sum('seconds'),
                'lessons_done' => (int) $courses->sum('lessons_done'),
                'quizzes_taken' => $quizzes->count(),
                'quizzes_passed' => $passedQuizzes,
                'quiz_avg' => $attempts->isNotEmpty() ? round($attempts->avg('percentage'), 1) : null,
                'quiz_best_avg' => $quizzes->isNotEmpty() ? round($quizzes->avg('best'), 1) : null,
                'assignment_avg' => $this->assignmentAverage(),
                'certificates' => $this->certificates()->count(),
            ],
            'courses' => $courses,
            'quizzes' => $quizzes,
            'attempts' => $attempts->sortByDesc('completed_at')->take(15)->values(),
            'score_trend' => $this->scoreTrend($attempts),
            'time_by_course' => [
                'labels' => $courses->where('seconds', '>', 0)->pluck('title')->map(fn ($t) => \Illuminate\Support\Str::limit($t, 22))->values()->all(),
                'series' => [['name' => 'Minutes', 'data' => $courses->where('seconds', '>', 0)->pluck('seconds')->map(fn ($s) => (int) round($s / 60))->values()->all()]],
            ],
            'weekly' => $this->weeklyLessons(),
            'certificates' => $this->certificates(),
            'assignments' => $this->assignments(),
        ];
    }

    /** One row per enrolled course. */
    public function courses(): Collection
    {
        $enrollments = Enrollment::where('user_id', $this->student->id)
            ->whereIn('course_id', $this->courseIds)
            ->with('course:id,title,slug,status,teacher_id', 'course.teacher:id,name')
            ->get();

        $lessonCounts = Lesson::query()
            ->join('chapters', 'chapters.id', '=', 'lessons.chapter_id')
            ->whereIn('chapters.course_id', $this->courseIds)
            ->where('chapters.is_published', true)->where('lessons.is_published', true)
            ->groupBy('chapters.course_id')
            ->selectRaw('chapters.course_id as course_id, COUNT(*) as total')
            ->pluck('total', 'course_id');

        $progress = LessonProgress::query()
            ->join('lessons', 'lessons.id', '=', 'lesson_progress.lesson_id')
            ->join('chapters', 'chapters.id', '=', 'lessons.chapter_id')
            ->where('lesson_progress.user_id', $this->student->id)
            ->whereIn('chapters.course_id', $this->courseIds)
            ->groupBy('chapters.course_id')
            ->selectRaw('chapters.course_id as course_id, SUM(lesson_progress.time_spent_seconds) as seconds,
                SUM(CASE WHEN lesson_progress.completed_at IS NOT NULL AND lessons.is_published = 1 AND chapters.is_published = 1 THEN 1 ELSE 0 END) as done')
            ->get()->keyBy('course_id');

        $quiz = QuizAttempt::query()
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->where('quiz_attempts.user_id', $this->student->id)
            ->where('quiz_attempts.status', 'graded')
            ->whereIn('quizzes.course_id', $this->courseIds)
            ->groupBy('quizzes.course_id')
            ->selectRaw('quizzes.course_id as course_id, AVG(quiz_attempts.percentage) as avg_percentage')
            ->pluck('avg_percentage', 'course_id');

        $certs = Certificate::where('user_id', $this->student->id)->whereIn('course_id', $this->courseIds)->whereNull('revoked_at')->get()->keyBy('course_id');

        return $enrollments->map(fn (Enrollment $e) => [
            'course_id' => $e->course_id,
            'title' => $e->course?->title ?? 'Deleted course',
            'teacher' => $e->course?->teacher?->name,
            'status' => $e->status,
            'progress' => round((float) $e->progress_percentage, 1),
            'lessons_done' => (int) ($progress[$e->course_id]->done ?? 0),
            'lessons_total' => (int) ($lessonCounts[$e->course_id] ?? 0),
            'seconds' => (int) ($progress[$e->course_id]->seconds ?? 0),
            'quiz_avg' => isset($quiz[$e->course_id]) ? round((float) $quiz[$e->course_id], 1) : null,
            'enrolled_at' => $e->enrolled_at,
            'completed_at' => $e->completed_at,
            'last_active' => $e->last_accessed_at,
            'certificate' => $certs[$e->course_id] ?? null,
        ])->sortBy(fn ($c) => [$c['status'] === 'dropped' ? 2 : ($c['status'] === 'completed' ? 1 : 0), strtolower($c['title'])])->values();
    }

    private function gradedAttempts(): Collection
    {
        return QuizAttempt::where('user_id', $this->student->id)
            ->where('status', 'graded')
            ->whereHas('quiz', fn ($q) => $q->whereIn('course_id', $this->courseIds))
            ->with('quiz:id,title,course_id,passing_score', 'quiz.course:id,title')
            ->orderBy('completed_at')
            ->get();
    }

    /** One row per quiz: attempts, best and latest score, passed. */
    public function quizzes(): Collection
    {
        $all = QuizAttempt::where('user_id', $this->student->id)
            ->whereNotNull('completed_at')
            ->whereHas('quiz', fn ($q) => $q->whereIn('course_id', $this->courseIds))
            ->with('quiz:id,title,course_id,passing_score,lesson_id', 'quiz.course:id,title')
            ->orderBy('completed_at')
            ->get()
            ->groupBy('quiz_id');

        return $all->map(function (Collection $attempts) {
            $quiz = $attempts->first()->quiz;
            $graded = $attempts->where('status', 'graded');
            $latest = $attempts->last();

            return [
                'quiz_id' => $quiz->id,
                'title' => $quiz->title,
                'course' => $quiz->course?->title,
                'final' => $quiz->lesson_id === null,
                'attempts' => $attempts->count(),
                'best' => $graded->isNotEmpty() ? round((float) $graded->max('percentage'), 1) : null,
                'latest' => $latest->status === 'graded' ? round((float) $latest->percentage, 1) : null,
                'pending' => $attempts->where('status', '!=', 'graded')->isNotEmpty(),
                'passing_score' => $quiz->passing_score,
                'passed' => $graded->contains(fn ($a) => $a->passed),
                'last_at' => $latest->completed_at,
            ];
        })->sortByDesc(fn ($q) => $q['last_at']?->timestamp ?? 0)->values();
    }

    /** Scores of the last 20 graded attempts, oldest first. */
    private function scoreTrend(Collection $attempts): array
    {
        $recent = $attempts->sortBy('completed_at')->slice(-20)->values();

        return [
            'labels' => $recent->map(fn ($a) => \App\Support\Regional::format($a->completed_at, 'M j') . ' · ' . \Illuminate\Support\Str::limit($a->quiz?->title, 18))->all(),
            'series' => [['name' => 'Score %', 'data' => $recent->map(fn ($a) => round((float) $a->percentage, 1))->all()]],
        ];
    }

    /** Lessons completed per week for the last 12 weeks. */
    private function weeklyLessons(): array
    {
        $start = CarbonImmutable::now()->startOfWeek()->subWeeks(11);
        $weeks = [];
        for ($i = 0; $i < 12; $i++) {
            $weeks[$start->addWeeks($i)->format('Y-m-d')] = 0;
        }

        LessonProgress::query()
            ->join('lessons', 'lessons.id', '=', 'lesson_progress.lesson_id')
            ->join('chapters', 'chapters.id', '=', 'lessons.chapter_id')
            ->where('lesson_progress.user_id', $this->student->id)
            ->whereIn('chapters.course_id', $this->courseIds)
            ->where('lesson_progress.completed_at', '>=', $start)
            ->pluck('lesson_progress.completed_at')
            ->each(function ($at) use (&$weeks) {
                $key = CarbonImmutable::parse($at)->startOfWeek()->format('Y-m-d');
                if (isset($weeks[$key])) {
                    $weeks[$key]++;
                }
            });

        return [
            'labels' => collect(array_keys($weeks))->map(fn ($d) => \App\Support\Regional::format(CarbonImmutable::parse($d), 'M j'))->all(),
            'series' => [['name' => 'Lessons completed', 'data' => array_values($weeks)]],
        ];
    }

    public function certificates(): Collection
    {
        return Certificate::where('user_id', $this->student->id)
            ->whereIn('course_id', $this->courseIds)
            ->whereNull('revoked_at')
            ->with('course:id,title')
            ->latest('issued_at')
            ->get();
    }

    private function assignments(): Collection
    {
        return AssignmentSubmission::where('user_id', $this->student->id)
            ->whereHas('assignment', fn ($q) => $q->whereIn('course_id', $this->courseIds))
            ->with('assignment:id,title,course_id,max_marks,due_at,lesson_id', 'assignment.course:id,title')
            ->latest('submitted_at')
            ->get();
    }

    private function assignmentAverage(): ?float
    {
        $avg = AssignmentSubmission::where('user_id', $this->student->id)
            ->where('status', 'graded')
            ->whereHas('assignment', fn ($q) => $q->whereIn('course_id', $this->courseIds))
            ->avg('percentage');

        return $avg === null ? null : round((float) $avg, 1);
    }

    /* ==================== EXPORT ==================== */

    public static function duration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '—';
        }

        return $seconds >= 3600 ? floor($seconds / 3600) . 'h ' . round(($seconds % 3600) / 60) . 'm' : max(1, (int) round($seconds / 60)) . ' min';
    }

    public function document(): array
    {
        $r = $this->report();
        $s = $r['summary'];
        $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . '%';

        $sections = [[
            'title' => 'Courses',
            'header' => ['Course', 'Status', 'Progress', 'Lessons', 'Time', 'Quiz avg %', 'Enrolled', 'Completed', 'Certificate'],
            'rows' => $r['courses']->map(fn ($c) => [
                $c['title'], ucfirst($c['status']), $c['progress'], $c['lessons_done'] . '/' . $c['lessons_total'], self::duration($c['seconds']),
                $c['quiz_avg'], \App\Support\Regional::format($c['enrolled_at'], 'M j, Y'), \App\Support\Regional::format($c['completed_at'], 'M j, Y'), $c['certificate']?->certificate_number,
            ])->all(),
            'align' => ['left', 'left', 'left', 'right', 'right', 'right', 'left', 'left', 'left'],
            'nowrap' => [1, 6, 7],
            'bar' => 2,
        ]];

        if ($r['quizzes']->isNotEmpty()) {
            $sections[] = [
                'title' => 'Quiz performance',
                'header' => ['Quiz', 'Course', 'Attempts', 'Best %', 'Latest %', 'Pass mark %', 'Result', 'Last attempt'],
                'rows' => $r['quizzes']->map(fn ($q) => [
                    $q['title'], $q['course'], $q['attempts'], $q['best'], $q['latest'], $q['passing_score'],
                    $q['passed'] ? 'Passed' : ($q['pending'] && $q['best'] === null ? 'Being graded' : 'Not yet passed'), \App\Support\Regional::format($q['last_at'], 'M j, Y'),
                ])->all(),
                'align' => ['left', 'left', 'right', 'right', 'right', 'right', 'left', 'left'],
                'nowrap' => [6, 7],
            ];
        }

        if ($r['assignments']->isNotEmpty()) {
            $sections[] = [
                'title' => 'Assignments',
                'header' => ['Assignment', 'Course', 'Submitted', 'Status', 'Score'],
                'rows' => $r['assignments']->map(fn ($a) => [
                    $a->assignment?->title, $a->assignment?->course?->title, \App\Support\Regional::format($a->submitted_at, 'M j, Y') . ($a->is_late ? ' (late)' : ''),
                    $a->status_label, $a->score_label,
                ])->all(),
            ];
        }

        if ($r['certificates']->isNotEmpty()) {
            $sections[] = [
                'title' => 'Certificates',
                'header' => ['Course', 'Certificate no.', 'Issued', 'Score'],
                'rows' => $r['certificates']->map(fn ($c) => [$c->course?->title, $c->certificate_number, \App\Support\Regional::format($c->issued_at, 'M j, Y'), $c->score !== null ? $pct($c->score) : null])->all(),
            ];
        }

        return [
            'title' => 'Learning report · ' . $this->student->name,
            'subtitle' => $this->student->email . ' · as of ' . \App\Support\Regional::format(now(), 'M j, Y'),
            'orientation' => 'landscape',
            'kpis' => [
                ['label' => 'Courses', 'value' => (string) $s['courses'], 'raw' => $s['courses'], 'hint' => $s['completed'] . ' completed · ' . $s['in_progress'] . ' in progress'],
                ['label' => 'Average progress', 'value' => $pct($s['avg_progress']), 'raw' => $s['avg_progress']],
                ['label' => 'Time learning', 'value' => self::duration($s['seconds']), 'raw' => round($s['seconds'] / 60), 'hint' => $s['lessons_done'] . ' lessons completed'],
                ['label' => 'Certificates', 'value' => (string) $s['certificates'], 'raw' => $s['certificates']],
                ['label' => 'Quizzes taken', 'value' => (string) $s['quizzes_taken'], 'raw' => $s['quizzes_taken'], 'hint' => $s['quizzes_passed'] . ' passed'],
                ['label' => 'Quiz average', 'value' => $pct($s['quiz_avg']), 'raw' => $s['quiz_avg'], 'hint' => 'all graded attempts'],
                ['label' => 'Best-score average', 'value' => $pct($s['quiz_best_avg']), 'raw' => $s['quiz_best_avg'], 'hint' => 'best attempt per quiz'],
                ['label' => 'Assignment average', 'value' => $pct($s['assignment_avg']), 'raw' => $s['assignment_avg']],
            ],
            'sections' => $sections,
        ];
    }
}
