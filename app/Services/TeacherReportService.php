<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\QuestionResponse;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Per-course reports for teachers (and admins): course performance and student progress.
 * Uses the same date ranges and bucketing as the admin analytics.
 */
class TeacherReportService extends AnalyticsService
{
    private Course $course;

    public function forCourse(Course $course, Request $request): static
    {
        $this->course = $course;
        $this->forRequest($course->organization, $request);

        return $this;
    }

    /** Enrollments that count as "students" (not dropped). */
    private function courseEnrollments()
    {
        return Enrollment::where('course_id', $this->course->id);
    }

    private function students()
    {
        return $this->courseEnrollments()->whereIn('status', ['active', 'completed']);
    }

    /** Published lessons in outline order, with chapter. */
    private function outline(): Collection
    {
        return Lesson::query()
            ->join('chapters', 'chapters.id', '=', 'lessons.chapter_id')
            ->where('chapters.course_id', $this->course->id)
            ->where('chapters.is_published', true)
            ->where('lessons.is_published', true)
            ->orderBy('chapters.order')->orderBy('lessons.order')
            ->select('lessons.*', 'chapters.title as chapter_title')
            ->get();
    }

    /* ==================== COURSE LIST ==================== */

    /** Summary row for each course the user manages. */
    public static function courseList(User $user): Collection
    {
        $courses = Course::manageableBy($user)
            ->withCount([
                'enrollments as students' => fn ($q) => $q->whereIn('status', ['active', 'completed']),
                'enrollments as completed' => fn ($q) => $q->where('status', 'completed'),
                'enrollments as inactive' => fn ($q) => $q->where('status', 'active')
                    ->where(fn ($w) => $w->whereNull('last_accessed_at')->orWhere('last_accessed_at', '<', now()->subDays(7))),
            ])
            ->withAvg(['enrollments as avg_progress' => fn ($q) => $q->whereIn('status', ['active', 'completed'])], 'progress_percentage')
            ->with('teacher:id,name')
            ->orderByRaw("CASE status WHEN 'published' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")
            ->orderBy('title')
            ->get();

        $quizAvg = QuizAttempt::query()
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->whereIn('quizzes.course_id', $courses->pluck('id'))
            ->where('quiz_attempts.status', 'graded')
            ->groupBy('quizzes.course_id')
            ->selectRaw('quizzes.course_id as course_id, AVG(quiz_attempts.percentage) as avg_percentage')
            ->pluck('avg_percentage', 'course_id');

        return $courses->map(function (Course $c) use ($quizAvg) {
            $c->completion_rate = $c->students ? round($c->completed / $c->students * 100, 1) : 0;
            $c->avg_progress = round((float) $c->avg_progress, 1);
            $c->quiz_avg = isset($quizAvg[$c->id]) ? round((float) $quizAvg[$c->id], 1) : null;

            return $c;
        });
    }

    /* ==================== COURSE PERFORMANCE ==================== */

    public function performance(): array
    {
        $course = $this->course;
        $studentCount = $this->students()->count();
        $completed = $this->courseEnrollments()->where('status', 'completed')->count();
        $lessons = $this->outline();
        $lessonIds = $lessons->pluck('id');

        $totalSeconds = (int) LessonProgress::whereIn('lesson_id', $lessonIds)
            ->whereIn('enrollment_id', $this->students()->pluck('id'))
            ->sum('time_spent_seconds');

        $quizIds = Quiz::where('course_id', $course->id)->pluck('id');
        $graded = QuizAttempt::whereIn('quiz_id', $quizIds)->where('status', 'graded');
        $gradedCount = (clone $graded)->count();

        $subs = AssignmentSubmission::whereIn('assignment_id', Assignment::where('course_id', $course->id)->pluck('id'))->where('status', 'graded');

        $kpis = [
            'students' => $studentCount,
            'completed' => $completed,
            'completion_rate' => $studentCount ? round($completed / $studentCount * 100, 1) : 0,
            'avg_progress' => round((float) $this->students()->avg('progress_percentage'), 1),
            'avg_time_seconds' => $studentCount ? (int) round($totalSeconds / $studentCount) : 0,
            'dropped' => $this->courseEnrollments()->where('status', 'dropped')->count(),
            'quiz_avg' => $gradedCount ? round((float) (clone $graded)->avg('percentage'), 1) : null,
            'quiz_pass_rate' => $gradedCount ? round((clone $graded)->where('passed', true)->count() / $gradedCount * 100, 1) : null,
            'assignment_avg' => (clone $subs)->exists() ? round((float) (clone $subs)->avg('percentage'), 1) : null,
            'certificates' => Certificate::where('course_id', $course->id)->whereNull('revoked_at')->count(),
            'period_enrollments' => $this->between($this->courseEnrollments(), 'enrolled_at')->count(),
            'period_completions' => $this->between($this->courseEnrollments(), 'completed_at')->count(),
        ];

        $enrolled = $this->between($this->courseEnrollments(), 'enrolled_at')->get(['enrolled_at']);
        $finished = $this->between($this->courseEnrollments(), 'completed_at')->get(['completed_at']);

        // Active learners per bucket (distinct students who opened a lesson).
        $views = LessonProgress::whereIn('lesson_id', $lessonIds)
            ->whereBetween('last_viewed_at', [$this->from, $this->to])
            ->get(['user_id', 'last_viewed_at']);
        $active = array_fill_keys(array_keys($this->buckets()), []);
        foreach ($views as $v) {
            $key = $this->bucketKey($v->last_viewed_at);
            if (isset($active[$key])) {
                $active[$key][$v->user_id] = true;
            }
        }

        return [
            'kpis' => $kpis,
            'trend' => [
                'labels' => $this->labels(),
                'series' => [
                    ['name' => 'Enrollments', 'data' => $this->series($enrolled, 'enrolled_at')],
                    ['name' => 'Completions', 'data' => $this->series($finished, 'completed_at')],
                ],
            ],
            'active' => [
                'labels' => $this->labels(),
                'series' => [['name' => 'Active learners', 'data' => array_values(array_map('count', $active))]],
            ],
            'lessons' => $this->lessonFunnel($lessons, $studentCount),
            'quizzes' => $this->quizBreakdown(),
            'questions' => $this->hardestQuestions($quizIds),
            'assignments' => Assignment::where('course_id', $course->id)->orderBy('due_at')->get()
                ->map(fn ($a) => ['assignment' => $a] + app(AssignmentService::class)->stats($a->setRelation('course', $course))),
        ];
    }

    /**
     * For each lesson: how many students opened it, completed it, and time spent.
     * The biggest drop between consecutive lessons is flagged.
     */
    private function lessonFunnel(Collection $lessons, int $studentCount): Collection
    {
        $enrollmentIds = $this->students()->pluck('id');

        $stats = LessonProgress::whereIn('lesson_id', $lessons->pluck('id'))
            ->whereIn('enrollment_id', $enrollmentIds)
            ->groupBy('lesson_id')
            ->select(
                'lesson_id',
                DB::raw('COUNT(*) as started'),
                DB::raw('SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) as completed'),
                DB::raw('AVG(time_spent_seconds) as avg_seconds')
            )
            ->get()
            ->keyBy('lesson_id');

        $rows = $lessons->values()->map(function ($lesson, $i) use ($stats, $studentCount) {
            $s = $stats[$lesson->id] ?? null;
            $completed = (int) ($s->completed ?? 0);

            return [
                'position' => $i + 1,
                'id' => $lesson->id,
                'title' => $lesson->title,
                'chapter' => $lesson->chapter_title,
                'type' => $lesson->content_type,
                'started' => (int) ($s->started ?? 0),
                'completed' => $completed,
                'completion_rate' => $studentCount ? round($completed / $studentCount * 100, 1) : 0,
                'avg_seconds' => (int) round((float) ($s->avg_seconds ?? 0)),
                'drop' => 0,
                'biggest_drop' => false,
            ];
        });

        // Drop = fall in completion rate from the previous lesson.
        $maxIndex = null;
        $maxDrop = 0;
        $rows = $rows->map(function ($row, $i) use ($rows, &$maxIndex, &$maxDrop) {
            if ($i > 0) {
                $row['drop'] = round(max(0, $rows[$i - 1]['completion_rate'] - $row['completion_rate']), 1);
                if ($row['drop'] > $maxDrop) {
                    $maxDrop = $row['drop'];
                    $maxIndex = $i;
                }
            }

            return $row;
        });

        if ($maxIndex !== null && $maxDrop >= 10) {
            $rows = $rows->map(fn ($r, $i) => $i === $maxIndex ? ['biggest_drop' => true] + $r : $r);
        }

        return $rows;
    }

    private function quizBreakdown(): Collection
    {
        return Quiz::where('course_id', $this->course->id)
            ->with('lesson:id,title')
            ->withCount('questions')
            ->orderByRaw('lesson_id IS NULL')->orderBy('id')
            ->get()
            ->map(function (Quiz $quiz) {
                $attempts = QuizAttempt::where('quiz_id', $quiz->id);
                $graded = (clone $attempts)->where('status', 'graded');
                $gradedCount = (clone $graded)->count();

                // Best result per student → how many students passed.
                $passedStudents = (clone $graded)->where('passed', true)->distinct()->count('user_id');
                $triedStudents = (clone $attempts)->whereNotNull('completed_at')->distinct()->count('user_id');

                return [
                    'quiz' => $quiz,
                    'attempts' => (clone $attempts)->whereNotNull('completed_at')->count(),
                    'students' => $triedStudents,
                    'average' => $gradedCount ? round((float) (clone $graded)->avg('percentage'), 1) : null,
                    'highest' => $gradedCount ? round((float) (clone $graded)->max('percentage'), 1) : null,
                    'lowest' => $gradedCount ? round((float) (clone $graded)->min('percentage'), 1) : null,
                    'pass_rate' => $gradedCount ? round((clone $graded)->where('passed', true)->count() / $gradedCount * 100, 1) : null,
                    'students_passed' => $passedStudents,
                    'students_not_passed' => max(0, $triedStudents - $passedStudents),
                    'pending' => (clone $attempts)->pendingReview()->count(),
                ];
            });
    }

    /** Questions students get wrong most often (needs at least 3 answers). */
    private function hardestQuestions(Collection $quizIds, int $limit = 8): Collection
    {
        if ($quizIds->isEmpty()) {
            return collect();
        }

        return QuestionResponse::query()
            ->join('questions', 'questions.id', '=', 'question_responses.question_id')
            ->join('quiz_attempts', 'quiz_attempts.id', '=', 'question_responses.quiz_attempt_id')
            ->whereIn('questions.quiz_id', $quizIds)
            ->where('quiz_attempts.status', 'graded')
            ->whereNotNull('question_responses.points_earned')
            ->groupBy('questions.id', 'questions.question_text', 'questions.type', 'questions.quiz_id', 'questions.points')
            ->havingRaw('COUNT(*) >= 3')
            ->select(
                'questions.id', 'questions.question_text', 'questions.type', 'questions.quiz_id', 'questions.points',
                DB::raw('COUNT(*) as answers'),
                DB::raw('AVG(CASE WHEN questions.points > 0 THEN question_responses.points_earned * 1.0 / questions.points ELSE 0 END) as score')
            )
            ->orderBy('score')
            ->take($limit)
            ->get()
            ->map(function ($q) {
                $q->score = round((float) $q->score * 100, 1);
                $q->quiz_title = Quiz::find($q->quiz_id)?->title;

                return $q;
            });
    }

    /* ==================== STUDENT PROGRESS REPORT ==================== */

    public const STUDENT_FILTERS = [
        'all' => 'All students',
        'active' => 'Active',
        'completed' => 'Completed',
        'not_started' => 'Not started',
        'inactive' => 'Inactive 7+ days',
        'behind' => 'Below 50% progress',
        'dropped' => 'Dropped',
    ];

    public const STUDENT_SORTS = [
        'name' => 'Name',
        'progress' => 'Progress',
        'last_active' => 'Last active',
        'time' => 'Time spent',
        'quiz' => 'Quiz average',
        'enrolled' => 'Enrolled date',
    ];

    public function studentProgress(string $filter = 'all', string $sort = 'name', ?string $search = null): array
    {
        $course = $this->course;
        $lessons = $this->outline();
        $lessonIds = $lessons->pluck('id');
        $quizIds = Quiz::where('course_id', $course->id)->where('is_published', true)->pluck('id');
        $assignmentIds = Assignment::visible()->where('course_id', $course->id)->pluck('id');

        $enrollments = $this->courseEnrollments()
            ->with('user:id,name,email')
            ->whereHas('user', fn ($q) => $search
                ? $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                : $q)
            ->when($filter === 'dropped', fn ($q) => $q->where('status', 'dropped'), fn ($q) => $filter === 'all' ? $q : $q->where('status', '!=', 'dropped'))
            ->when($filter === 'active', fn ($q) => $q->where('status', 'active'))
            ->when($filter === 'completed', fn ($q) => $q->where('status', 'completed'))
            ->when($filter === 'not_started', fn ($q) => $q->where('status', 'active')->whereDoesntHave('lessonProgress'))
            ->when($filter === 'inactive', fn ($q) => $q->where('status', 'active')
                ->where(fn ($w) => $w->whereNull('last_accessed_at')->orWhere('last_accessed_at', '<', now()->subDays(7))))
            ->when($filter === 'behind', fn ($q) => $q->where('status', 'active')->where('progress_percentage', '<', 50))
            ->get();

        $userIds = $enrollments->pluck('user_id');

        $progress = LessonProgress::whereIn('lesson_id', $lessonIds)->whereIn('user_id', $userIds)
            ->groupBy('user_id')
            ->select('user_id',
                DB::raw('SUM(time_spent_seconds) as seconds'),
                DB::raw('SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) as done'))
            ->get()->keyBy('user_id');

        $quiz = QuizAttempt::whereIn('quiz_id', $quizIds)->whereIn('user_id', $userIds)->where('status', 'graded')
            ->groupBy('user_id')
            ->select('user_id',
                DB::raw('AVG(percentage) as avg'),
                DB::raw('COUNT(DISTINCT CASE WHEN passed = 1 THEN quiz_id END) as passed'))
            ->get()->keyBy('user_id');

        $assign = AssignmentSubmission::whereIn('assignment_id', $assignmentIds)->whereIn('user_id', $userIds)
            ->groupBy('user_id')
            ->select('user_id',
                DB::raw('COUNT(*) as submitted'),
                DB::raw("AVG(CASE WHEN status = 'graded' THEN percentage END) as avg"))
            ->get()->keyBy('user_id');

        $certs = Certificate::where('course_id', $course->id)->whereNull('revoked_at')->whereIn('user_id', $userIds)->pluck('user_id')->flip();

        $rows = $enrollments->map(fn (Enrollment $e) => [
            'user_id' => $e->user_id,
            'name' => $e->user?->name ?? 'Deleted user',
            'email' => $e->user?->email,
            'status' => $e->status,
            'enrolled_at' => $e->enrolled_at,
            'last_active' => $e->last_accessed_at,
            'progress' => round((float) $e->progress_percentage, 1),
            'lessons_done' => (int) ($progress[$e->user_id]->done ?? 0),
            'lessons_total' => $lessonIds->count(),
            'seconds' => (int) ($progress[$e->user_id]->seconds ?? 0),
            'quiz_avg' => isset($quiz[$e->user_id]) ? round((float) $quiz[$e->user_id]->avg, 1) : null,
            'quizzes_passed' => (int) ($quiz[$e->user_id]->passed ?? 0),
            'quizzes_total' => $quizIds->count(),
            'assignments_submitted' => (int) ($assign[$e->user_id]->submitted ?? 0),
            'assignments_total' => $assignmentIds->count(),
            'assignment_avg' => isset($assign[$e->user_id]) && $assign[$e->user_id]->avg !== null ? round((float) $assign[$e->user_id]->avg, 1) : null,
            'certificate' => isset($certs[$e->user_id]),
        ]);

        $rows = match ($sort) {
            'progress' => $rows->sortByDesc('progress'),
            'last_active' => $rows->sortByDesc(fn ($r) => $r['last_active']?->timestamp ?? 0),
            'time' => $rows->sortByDesc('seconds'),
            'quiz' => $rows->sortByDesc(fn ($r) => $r['quiz_avg'] ?? -1),
            'enrolled' => $rows->sortByDesc(fn ($r) => $r['enrolled_at']?->timestamp ?? 0),
            default => $rows->sortBy(fn ($r) => strtolower($r['name'])),
        };

        // Counts for the filter chips (ignore search so the chips stay stable).
        $all = $this->courseEnrollments();
        $counts = [
            'all' => (clone $all)->count(),
            'active' => (clone $all)->where('status', 'active')->count(),
            'completed' => (clone $all)->where('status', 'completed')->count(),
            'not_started' => (clone $all)->where('status', 'active')->whereDoesntHave('lessonProgress')->count(),
            'inactive' => (clone $all)->where('status', 'active')->where(fn ($w) => $w->whereNull('last_accessed_at')->orWhere('last_accessed_at', '<', now()->subDays(7)))->count(),
            'behind' => (clone $all)->where('status', 'active')->where('progress_percentage', '<', 50)->count(),
            'dropped' => (clone $all)->where('status', 'dropped')->count(),
        ];

        return [
            'rows' => $rows->values(),
            'counts' => $counts,
            'filter' => array_key_exists($filter, self::STUDENT_FILTERS) ? $filter : 'all',
            'sort' => array_key_exists($sort, self::STUDENT_SORTS) ? $sort : 'name',
            'totals' => ['lessons' => $lessonIds->count(), 'quizzes' => $quizIds->count(), 'assignments' => $assignmentIds->count()],
        ];
    }

    /* ==================== PDF / EXCEL DOCUMENTS ==================== */

    private static function minutes(int $seconds): string
    {
        if ($seconds <= 0) {
            return '—';
        }

        return $seconds >= 3600 ? floor($seconds / 3600) . 'h ' . round(($seconds % 3600) / 60) . 'm' : max(1, (int) round($seconds / 60)) . ' min';
    }

    public function courseDocument(): array
    {
        $d = $this->performance();
        $k = $d['kpis'];
        $range = $this->range();
        $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . '%';
        $r1 = fn ($v) => $v === null ? null : round((float) $v, 1);

        $sections = [[
            'title' => 'Lesson by lesson',
            'header' => ['#', 'Chapter', 'Lesson', 'Opened', 'Completed', 'Completion %', 'Avg minutes'],
            'rows' => $d['lessons']->map(fn ($l) => [$l['position'], $l['chapter'], $l['title'] . ($l['biggest_drop'] ? '  (biggest drop)' : ''), $l['started'], $l['completed'], $l['completion_rate'], round($l['avg_seconds'] / 60, 1)])->all(),
            'align' => ['right', 'left', 'left', 'right', 'right', 'left', 'right'],
            'bar' => 5,
            'note' => 'Completion % = share of current students who completed the lesson (all-time).',
        ]];

        if ($d['quizzes']->isNotEmpty()) {
            $sections[] = [
                'title' => 'Quiz results',
                'header' => ['Quiz', 'Students', 'Attempts', 'Average %', 'Lowest %', 'Highest %', 'Pass rate %', 'Passed', 'Not yet passed'],
                'rows' => $d['quizzes']->map(fn ($q) => [$q['quiz']->title, $q['students'], $q['attempts'], $r1($q['average']), $r1($q['lowest']), $r1($q['highest']), $r1($q['pass_rate']), $q['students_passed'], $q['students_not_passed']])->all(),
                'align' => ['left', 'right', 'right', 'right', 'right', 'right', 'right', 'right', 'right'],
            ];
        }
        if ($d['questions']->isNotEmpty()) {
            $sections[] = [
                'title' => 'Hardest questions',
                'header' => ['Question', 'Quiz', 'Answers', 'Avg score %'],
                'rows' => $d['questions']->map(fn ($q) => [\Illuminate\Support\Str::limit(strip_tags($q->question_text), 120), $q->quiz_title, (int) $q->answers, $q->score])->all(),
                'align' => ['left', 'left', 'right', 'right'],
            ];
        }
        if ($d['assignments']->isNotEmpty()) {
            $sections[] = [
                'title' => 'Assignment results',
                'header' => ['Assignment', 'Submitted', 'Missing', 'Late', 'Average %', 'Pass rate %'],
                'rows' => $d['assignments']->map(fn ($a) => [$a['assignment']->title, $a['submitted'], $a['missing'], $a['late'], $a['graded'] ? $a['average'] : null, $a['graded'] ? $a['pass_rate'] : null])->all(),
                'align' => ['left', 'right', 'right', 'right', 'right', 'right'],
            ];
        }

        return [
            'title' => 'Course report · ' . $this->course->title,
            'subtitle' => ucfirst($this->course->status) . ($this->course->teacher ? ' · ' . $this->course->teacher->name : '')
                . ' · ' . $k['period_enrollments'] . ' enrolled and ' . $k['period_completions'] . ' completed in ' . strtolower($range['label']),
            'orientation' => 'portrait',
            'kpis' => [
                ['label' => 'Students', 'value' => (string) $k['students'], 'raw' => $k['students'], 'hint' => $k['dropped'] . ' dropped'],
                ['label' => 'Completion', 'value' => $pct($k['completion_rate']), 'raw' => $k['completion_rate'], 'hint' => $k['completed'] . ' completed'],
                ['label' => 'Avg progress', 'value' => $pct($k['avg_progress']), 'raw' => $k['avg_progress']],
                ['label' => 'Avg time per student', 'value' => self::minutes($k['avg_time_seconds']), 'raw' => round($k['avg_time_seconds'] / 60)],
                ['label' => 'Quiz average', 'value' => $pct($k['quiz_avg']), 'raw' => $k['quiz_avg']],
                ['label' => 'Quiz pass rate', 'value' => $pct($k['quiz_pass_rate']), 'raw' => $k['quiz_pass_rate']],
                ['label' => 'Assignment average', 'value' => $pct($k['assignment_avg']), 'raw' => $k['assignment_avg']],
                ['label' => 'Certificates', 'value' => (string) $k['certificates'], 'raw' => $k['certificates']],
            ],
            'sections' => $sections,
        ];
    }

    public function studentsDocument(string $filter, string $sort, ?string $search): array
    {
        $d = $this->studentProgress($filter, $sort, $search);
        [$header, $rows] = $this->studentsCsv($filter, $sort, $search);

        // PDF: a compact table that fits a landscape page.
        $pdfRows = $d['rows']->map(fn ($r) => [
            $r['name'], ucfirst($r['status']), $r['progress'], $r['lessons_done'] . '/' . $r['lessons_total'], self::minutes($r['seconds']),
            $r['quiz_avg'], $r['quizzes_passed'] . '/' . $r['quizzes_total'], $r['assignments_submitted'] . '/' . $r['assignments_total'], $r['assignment_avg'],
            \App\Support\Regional::format($r['last_active'], 'M j, Y') ?? 'Not started', $r['certificate'] ? 'Yes' : '',
        ])->all();

        return [
            'title' => 'Student progress · ' . $this->course->title,
            'subtitle' => self::STUDENT_FILTERS[$d['filter']] . ' (' . $d['rows']->count() . ')' . ($search ? ' · search "' . $search . '"' : '') . ' · sorted by ' . strtolower(self::STUDENT_SORTS[$d['sort']]),
            'orientation' => 'landscape',
            'kpis' => [],
            'sections' => [[
                'title' => 'Students',
                'header' => ['Student', 'Status', 'Progress', 'Lessons', 'Time', 'Quiz avg %', 'Quizzes passed', 'Assignments', 'Assignment avg %', 'Last active', 'Certificate'],
                'rows' => $pdfRows,
                'align' => ['left', 'left', 'left', 'right', 'right', 'right', 'right', 'right', 'right', 'left', 'left'],
                'nowrap' => [1, 9],
                'bar' => 2,
            ]],
            // Excel gets the full CSV table (with e-mails and exact numbers).
            'excel_sections' => [['title' => 'Students', 'header' => $header, 'rows' => $rows]],
        ];
    }

    /* ==================== CSV ==================== */

    public function courseCsv(): array
    {
        $data = $this->performance();

        $rows = $data['lessons']->map(fn ($l) => [
            $l['position'], $l['chapter'], $l['title'], $l['type'], $l['started'], $l['completed'], $l['completion_rate'], round($l['avg_seconds'] / 60, 1),
        ])->all();

        return [['#', 'Chapter', 'Lesson', 'Type', 'Students opened', 'Students completed', 'Completion %', 'Avg minutes'], $rows];
    }

    public function studentsCsv(string $filter, string $sort, ?string $search): array
    {
        $data = $this->studentProgress($filter, $sort, $search);

        $rows = $data['rows']->map(fn ($r) => [
            $r['name'], $r['email'], $r['status'], $r['enrolled_at']?->format('Y-m-d'), $r['last_active']?->format('Y-m-d H:i'),
            $r['progress'], $r['lessons_done'] . '/' . $r['lessons_total'], round($r['seconds'] / 60),
            $r['quiz_avg'], $r['quizzes_passed'] . '/' . $r['quizzes_total'],
            $r['assignments_submitted'] . '/' . $r['assignments_total'], $r['assignment_avg'], $r['certificate'] ? 'Yes' : 'No',
        ])->all();

        return [[
            'Student', 'Email', 'Status', 'Enrolled', 'Last active', 'Progress %', 'Lessons done', 'Minutes spent',
            'Quiz avg %', 'Quizzes passed', 'Assignments submitted', 'Assignment avg %', 'Certificate',
        ], $rows];
    }
}
