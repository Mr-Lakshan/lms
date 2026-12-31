<?php

namespace App\Services;

use App\Models\AssignmentSubmission;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\Organization;
use App\Models\QuizAttempt;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Organization analytics for org admins.
 *
 * All figures are scoped to one organization and to a date range. Time series are
 * bucketed in PHP (day / week / month, chosen from the range length) so the same
 * code runs on MySQL and SQLite.
 */
class AnalyticsService
{
    public const RANGES = [
        '7d' => 'Last 7 days',
        '30d' => 'Last 30 days',
        '90d' => 'Last 90 days',
        '12m' => 'Last 12 months',
        'ytd' => 'This year',
        'custom' => 'Custom',
    ];

    protected Organization $org;
    protected CarbonImmutable $from;
    protected CarbonImmutable $to;
    protected string $range;

    /* ==================== RANGE ==================== */

    public function forRequest(Organization $org, Request $request): static
    {
        $this->org = $org;
        $this->range = array_key_exists($request->input('range'), self::RANGES) ? $request->input('range') : '30d';

        $now = CarbonImmutable::now();
        [$from, $to] = match ($this->range) {
            '7d' => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
            '90d' => [$now->subDays(89)->startOfDay(), $now->endOfDay()],
            '12m' => [$now->subMonths(11)->startOfMonth(), $now->endOfDay()],
            'ytd' => [$now->startOfYear(), $now->endOfDay()],
            'custom' => $this->customRange($request, $now),
            default => [$now->subDays(29)->startOfDay(), $now->endOfDay()],
        };

        $this->from = $from;
        $this->to = $to;

        return $this;
    }

    protected function customRange(Request $request, CarbonImmutable $now): array
    {
        try {
            $from = $request->filled('from') ? CarbonImmutable::parse($request->input('from'))->startOfDay() : $now->subDays(29)->startOfDay();
            $to = $request->filled('to') ? CarbonImmutable::parse($request->input('to'))->endOfDay() : $now->endOfDay();
        } catch (\Throwable) {
            return [$now->subDays(29)->startOfDay(), $now->endOfDay()];
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }

        // Keep it sane: at most 5 years.
        if ($from->lt($to->subYears(5))) {
            $from = $to->subYears(5)->startOfDay();
        }

        return [$from, $to];
    }

    public function range(): array
    {
        return [
            'key' => $this->range,
            'label' => $this->range === 'custom'
                ? \App\Support\Regional::format($this->from, 'M j, Y') . ' – ' . \App\Support\Regional::format($this->to, 'M j, Y')
                : self::RANGES[$this->range],
            'from' => $this->from,
            'to' => $this->to,
            'granularity' => $this->granularity(),
        ];
    }

    /** Same-length window right before the selected one, for "vs previous period". */
    protected function previous(): array
    {
        $seconds = $this->to->getTimestamp() - $this->from->getTimestamp();
        $prevTo = $this->from->subSecond();

        return [$prevTo->subSeconds($seconds), $prevTo];
    }

    protected function granularity(): string
    {
        $days = $this->from->diffInDays($this->to);

        return $days <= 31 ? 'day' : ($days <= 182 ? 'week' : 'month');
    }

    /** @return array<string,string> bucket key => label, in order */
    protected function buckets(): array
    {
        $g = $this->granularity();
        $cursor = match ($g) {
            'day' => $this->from->startOfDay(),
            'week' => $this->from->startOfWeek(),
            default => $this->from->startOfMonth(),
        };

        $out = [];
        while ($cursor->lte($this->to)) {
            $out[$this->bucketKey($cursor)] = match ($g) {
                'day' => \App\Support\Regional::format($cursor, 'M j'),
                'week' => \App\Support\Regional::format($cursor, 'M j'),
                default => \App\Support\Regional::format($cursor, 'M Y'),
            };
            $cursor = match ($g) {
                'day' => $cursor->addDay(),
                'week' => $cursor->addWeek(),
                default => $cursor->addMonth(),
            };
        }

        return $out;
    }

    protected function bucketKey($date): string
    {
        $date = CarbonImmutable::parse($date);

        return match ($this->granularity()) {
            'day' => $date->format('Y-m-d'),
            'week' => $date->startOfWeek()->format('Y-m-d'),
            default => $date->format('Y-m'),
        };
    }

    /**
     * Count (or sum) rows per bucket.
     *
     * @param  iterable<object|array>  $rows
     */
    protected function series(iterable $rows, string $dateField, ?string $sumField = null): array
    {
        $buckets = array_fill_keys(array_keys($this->buckets()), 0);

        foreach ($rows as $row) {
            $date = data_get($row, $dateField);
            if (empty($date)) {
                continue;
            }
            $key = $this->bucketKey($date);
            if (array_key_exists($key, $buckets)) {
                $buckets[$key] += $sumField ? (float) data_get($row, $sumField) : 1;
            }
        }

        return array_values($buckets);
    }

    protected function labels(): array
    {
        return array_values($this->buckets());
    }

    /* ==================== BASE QUERIES ==================== */

    private ?Collection $courseIdsMemo = null;

    protected function courseIds(): Collection
    {
        // Asked for by most charts; one query per page is enough.
        return $this->courseIdsMemo ??= Course::withTrashed()->where('organization_id', $this->org->id)->pluck('id');
    }

    protected function enrollments()
    {
        return Enrollment::query()->whereIn('enrollments.course_id', $this->courseIds());
    }

    protected function between($query, string $column, ?array $window = null)
    {
        [$from, $to] = $window ?? [$this->from, $this->to];

        return $query->whereBetween($column, [$from, $to]);
    }

    protected function delta(float $current, float $previous): ?float
    {
        if ($previous == 0.0) {
            return $current > 0 ? null : 0.0;  // null = "new", no % to show
        }

        return round(($current - $previous) / $previous * 100, 1);
    }

    /* ==================== OVERVIEW ==================== */

    public function overview(): array
    {
        $prev = $this->previous();
        $orgId = $this->org->id;
        $courseIds = $this->courseIds();

        $metric = function (callable $fn) use ($prev) {
            $current = (float) $fn(null);
            $previous = (float) $fn($prev);

            return ['value' => $current, 'previous' => $previous, 'delta' => $this->delta($current, $previous)];
        };

        $kpis = [
            'new_students' => $metric(fn ($w) => $this->between(User::where('organization_id', $orgId)->where('role', 'student'), 'created_at', $w)->count()),
            'enrollments' => $metric(fn ($w) => $this->between($this->enrollments(), 'enrolled_at', $w)->count()),
            'completions' => $metric(fn ($w) => $this->between($this->enrollments(), 'completed_at', $w)->count()),
            'active_learners' => $metric(fn ($w) => $this->between(
                LessonProgress::whereHas('lesson.chapter', fn ($q) => $q->whereIn('course_id', $courseIds)), 'last_viewed_at', $w
            )->distinct()->count('user_id')),
            'revenue' => $metric(fn ($w) => $this->between($this->enrollments(), 'enrolled_at', $w)->sum('amount_paid')),
            'avg_score' => $metric(fn ($w) => round((float) $this->between(QuizAttempt::forOrganization($orgId)->where('status', 'graded'), 'completed_at', $w)->avg('percentage'), 1)),
        ];
        // No graded quizzes in the period: show a dash, not "0%".
        $kpis['avg_score']['empty'] = ! $this->between(QuizAttempt::forOrganization($orgId)->where('status', 'graded'), 'completed_at')->exists();

        $enrolled = $this->between($this->enrollments(), 'enrolled_at')->get(['enrolled_at']);
        $completed = $this->between($this->enrollments(), 'completed_at')->get(['completed_at']);

        $topCourses = Course::where('organization_id', $orgId)
            ->withCount(['enrollments as period_enrollments' => fn ($q) => $this->between($q, 'enrolled_at')])
            ->withCount(['enrollments as period_completions' => fn ($q) => $this->between($q, 'completed_at')])
            ->get(['id', 'title'])
            ->filter(fn ($c) => $c->period_enrollments > 0)
            ->sortByDesc('period_enrollments')
            ->take(5)
            ->values();

        return [
            'kpis' => $kpis,
            'trend' => [
                'labels' => $this->labels(),
                'series' => [
                    ['name' => 'Enrollments', 'data' => $this->series($enrolled, 'enrolled_at')],
                    ['name' => 'Completions', 'data' => $this->series($completed, 'completed_at')],
                ],
            ],
            'top_courses' => $topCourses,
            'totals' => [
                'users' => User::where('organization_id', $orgId)->count(),
                'students' => User::where('organization_id', $orgId)->where('role', 'student')->count(),
                'courses' => Course::where('organization_id', $orgId)->count(),
                'published' => Course::where('organization_id', $orgId)->where('status', 'published')->count(),
                'enrollments' => $this->enrollments()->count(),
                'certificates' => Certificate::where('organization_id', $orgId)->whereNull('revoked_at')->count(),
                'revenue' => (float) $this->enrollments()->sum('amount_paid'),
            ],
        ];
    }

    /* ==================== USERS ==================== */

    public function users(): array
    {
        $orgId = $this->org->id;
        $users = User::where('organization_id', $orgId);
        $courseIds = $this->courseIds();

        $roles = [];
        foreach (['org_admin' => 'Admins', 'teacher' => 'Teachers', 'student' => 'Students'] as $role => $label) {
            $q = (clone $users)->where('role', $role);
            $roles[] = [
                'role' => $label,
                'total' => (clone $q)->count(),
                'active' => (clone $q)->where('is_active', true)->count(),
                'inactive' => (clone $q)->where('is_active', false)->count(),
                'new' => $this->between(clone $q, 'created_at')->count(),
            ];
        }

        $signups = $this->between(clone $users, 'created_at')->get(['created_at', 'role']);

        $views = LessonProgress::query()
            ->whereHas('lesson.chapter', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->whereBetween('last_viewed_at', [$this->from, $this->to])
            ->get(['user_id', 'last_viewed_at']);

        // Active learners per bucket = distinct students with a lesson opened in that bucket.
        $activeBuckets = array_fill_keys(array_keys($this->buckets()), []);
        foreach ($views as $v) {
            $key = $this->bucketKey($v->last_viewed_at);
            if (isset($activeBuckets[$key])) {
                $activeBuckets[$key][$v->user_id] = true;
            }
        }

        $students = (clone $users)->where('role', 'student');
        $studentIds = (clone $students)->pluck('id');
        $enrolledIds = $this->enrollments()->distinct()->pluck('user_id');
        $recentlyActive = $this->enrollments()->where('last_accessed_at', '>=', now()->subDays(30))->distinct()->pluck('user_id');

        $topLearners = User::query()
            ->whereIn('users.id', $studentIds)
            ->join('lesson_progress', 'lesson_progress.user_id', '=', 'users.id')
            ->whereBetween('lesson_progress.last_viewed_at', [$this->from, $this->to])
            ->groupBy('users.id', 'users.name', 'users.email')
            ->select(
                'users.id', 'users.name', 'users.email',
                DB::raw('SUM(lesson_progress.time_spent_seconds) as seconds'),
                DB::raw('SUM(CASE WHEN lesson_progress.completed_at IS NOT NULL THEN 1 ELSE 0 END) as lessons_done')
            )
            ->orderByDesc('seconds')
            ->take(10)
            ->get();

        return [
            'roles' => $roles,
            'signups' => [
                'labels' => $this->labels(),
                'series' => [
                    ['name' => 'Students', 'data' => $this->series($signups->where('role', 'student'), 'created_at')],
                    ['name' => 'Staff', 'data' => $this->series($signups->whereIn('role', ['teacher', 'org_admin']), 'created_at')],
                ],
            ],
            'active' => [
                'labels' => $this->labels(),
                'series' => [['name' => 'Active learners', 'data' => array_values(array_map('count', $activeBuckets))]],
            ],
            'engagement' => [
                'students' => $studentIds->count(),
                'never_enrolled' => $studentIds->diff($enrolledIds)->count(),
                'active_30d' => $recentlyActive->intersect($studentIds)->count(),
                'inactive_30d' => $enrolledIds->intersect($studentIds)->diff($recentlyActive)->count(),
                'avg_courses' => $studentIds->count() ? round($this->enrollments()->whereIn('user_id', $studentIds)->count() / $studentIds->count(), 1) : 0,
            ],
            'top_learners' => $topLearners,
        ];
    }

    /* ==================== COURSES ==================== */

    public const COURSE_SORTS = [
        'enrollments' => 'Enrollments (period)',
        'students' => 'Students (total)',
        'completion' => 'Completion rate',
        'progress' => 'Average progress',
        'score' => 'Average quiz score',
        'revenue' => 'Revenue (period)',
        'title' => 'Title',
    ];

    public function courses(string $sort = 'enrollments'): array
    {
        $courses = Course::where('organization_id', $this->org->id)
            ->with('teacher:id,name')
            ->withCount([
                'lessons',
                'enrollments as period_enrollments' => fn ($q) => $this->between($q, 'enrolled_at'),
                'enrollments as period_completions' => fn ($q) => $this->between($q, 'completed_at'),
                'enrollments as students' => fn ($q) => $q->whereIn('status', ['active', 'completed']),
                'enrollments as completed' => fn ($q) => $q->where('status', 'completed'),
                'enrollments as dropped' => fn ($q) => $q->where('status', 'dropped'),
            ])
            ->withAvg(['enrollments as avg_progress' => fn ($q) => $q->whereIn('status', ['active', 'completed'])], 'progress_percentage')
            ->withSum(['enrollments as period_revenue' => fn ($q) => $this->between($q, 'enrolled_at')], 'amount_paid')
            ->withSum('enrollments as total_revenue', 'amount_paid')
            ->get();

        $quizScores = QuizAttempt::query()
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->whereIn('quizzes.course_id', $courses->pluck('id'))
            ->where('quiz_attempts.status', 'graded')
            ->groupBy('quizzes.course_id')
            ->selectRaw('quizzes.course_id as course_id, AVG(quiz_attempts.percentage) as avg_percentage')
            ->pluck('avg_percentage', 'course_id');

        $assignmentScores = AssignmentSubmission::query()
            ->join('assignments', 'assignments.id', '=', 'assignment_submissions.assignment_id')
            ->whereIn('assignments.course_id', $courses->pluck('id'))
            ->where('assignment_submissions.status', 'graded')
            ->groupBy('assignments.course_id')
            ->selectRaw('assignments.course_id as course_id, AVG(assignment_submissions.percentage) as avg_percentage')
            ->pluck('avg_percentage', 'course_id');

        $rows = $courses->map(function (Course $c) use ($quizScores, $assignmentScores) {
            return [
                'id' => $c->id,
                'title' => $c->title,
                'status' => $c->status,
                'teacher' => $c->teacher?->name,
                'price' => (float) $c->price,
                'lessons' => $c->lessons_count,
                'period_enrollments' => $c->period_enrollments,
                'period_completions' => $c->period_completions,
                'students' => $c->students,
                'completed' => $c->completed,
                'dropped' => $c->dropped,
                'completion_rate' => $c->students ? round($c->completed / $c->students * 100, 1) : 0,
                'avg_progress' => round((float) $c->avg_progress, 1),
                'quiz_score' => isset($quizScores[$c->id]) ? round((float) $quizScores[$c->id], 1) : null,
                'assignment_score' => isset($assignmentScores[$c->id]) ? round((float) $assignmentScores[$c->id], 1) : null,
                'period_revenue' => (float) $c->period_revenue,
                'total_revenue' => (float) $c->total_revenue,
            ];
        });

        $key = match ($sort) {
            'students' => 'students',
            'completion' => 'completion_rate',
            'progress' => 'avg_progress',
            'score' => 'quiz_score',
            'revenue' => 'period_revenue',
            'title' => 'title',
            default => 'period_enrollments',
        };

        $rows = $key === 'title'
            ? $rows->sortBy(fn ($r) => strtolower($r['title']))
            : $rows->sortByDesc(fn ($r) => $r[$key] ?? -1);

        return [
            'rows' => $rows->values(),
            'status' => [
                'published' => $courses->where('status', 'published')->count(),
                'draft' => $courses->where('status', 'draft')->count(),
                'archived' => $courses->where('status', 'archived')->count(),
            ],
            'sort' => array_key_exists($sort, self::COURSE_SORTS) ? $sort : 'enrollments',
        ];
    }

    /* ==================== ENROLLMENTS ==================== */

    public function enrollmentsReport(): array
    {
        $enrolled = $this->between($this->enrollments(), 'enrolled_at')->get(['enrolled_at', 'enrolled_by']);
        $completed = $this->between($this->enrollments(), 'completed_at')->get(['enrolled_at', 'completed_at']);

        $days = $completed->filter(fn ($e) => $e->enrolled_at && $e->completed_at)
            ->map(fn ($e) => $e->enrolled_at->diffInHours($e->completed_at) / 24);

        $all = $this->enrollments();
        $total = (clone $all)->count();

        $byCourse = Course::where('organization_id', $this->org->id)
            ->withCount(['enrollments as period_enrollments' => fn ($q) => $this->between($q, 'enrolled_at')])
            ->get(['id', 'title'])
            ->filter(fn ($c) => $c->period_enrollments > 0)
            ->sortByDesc('period_enrollments')
            ->take(10)
            ->values();

        return [
            'trend' => [
                'labels' => $this->labels(),
                'series' => [
                    ['name' => 'Enrollments', 'data' => $this->series($enrolled, 'enrolled_at')],
                    ['name' => 'Completions', 'data' => $this->series($completed, 'completed_at')],
                ],
            ],
            'period' => [
                'enrollments' => $enrolled->count(),
                'completions' => $completed->count(),
                'self' => $enrolled->whereNull('enrolled_by')->count(),
                'added' => $enrolled->whereNotNull('enrolled_by')->count(),
                'avg_days_to_complete' => $days->isNotEmpty() ? round($days->avg(), 1) : null,
            ],
            'status' => [
                'total' => $total,
                'active' => (clone $all)->where('status', 'active')->count(),
                'completed' => (clone $all)->where('status', 'completed')->count(),
                'dropped' => (clone $all)->where('status', 'dropped')->count(),
            ],
            'by_course' => $byCourse,
            'recent' => $this->between($this->enrollments(), 'enrolled_at')
                ->with(['user:id,name,email', 'course:id,title', 'enrolledBy:id,name'])
                ->latest('enrolled_at')
                ->take(10)
                ->get(),
        ];
    }

    /* ==================== REVENUE ==================== */

    public function revenue(): array
    {
        $prev = $this->previous();
        $paid = fn ($w = null) => $this->between($this->enrollments(), 'enrolled_at', $w)->where('amount_paid', '>', 0);

        $rows = $paid()->get(['enrolled_at', 'amount_paid']);
        $current = (float) $rows->sum('amount_paid');
        $previous = (float) $paid($prev)->sum('amount_paid');

        $byCourse = Course::withTrashed()->where('organization_id', $this->org->id)
            ->withCount(['enrollments as paid_enrollments' => fn ($q) => $this->between($q, 'enrolled_at')->where('amount_paid', '>', 0)])
            ->withSum(['enrollments as period_revenue' => fn ($q) => $this->between($q, 'enrolled_at')], 'amount_paid')
            ->withSum('enrollments as total_revenue', 'amount_paid')
            ->get(['id', 'title', 'price', 'deleted_at'])
            ->filter(fn ($c) => (float) $c->total_revenue > 0 || (float) $c->price > 0)
            ->sortByDesc(fn ($c) => (float) $c->period_revenue)
            ->values();

        return [
            'has_paid' => Course::where('organization_id', $this->org->id)->where('price', '>', 0)->exists()
                || $this->enrollments()->where('amount_paid', '>', 0)->exists(),
            'total' => $current,
            'previous' => $previous,
            'delta' => $this->delta($current, $previous),
            'paid_enrollments' => $rows->count(),
            'average' => $rows->count() ? round($current / $rows->count(), 2) : 0,
            'all_time' => (float) $this->enrollments()->sum('amount_paid'),
            'trend' => [
                'labels' => $this->labels(),
                'series' => [['name' => 'Revenue', 'data' => array_map(fn ($v) => round($v, 2), $this->series($rows, 'enrolled_at', 'amount_paid'))]],
            ],
            'by_course' => $byCourse,
        ];
    }

    /* ==================== PDF / EXCEL DOCUMENT ==================== */

    /** Report document for ReportExporter (Excel sheets / PDF sections). */
    public function document(string $tab, string $currency = '$'): array
    {
        $range = $this->range();
        $money = fn ($v) => $currency . number_format((float) $v, 2);
        $pct = fn ($v) => $v === null ? null : round((float) $v, 1);
        $num = fn ($v) => (int) $v;
        $kpi = fn ($label, $metric, $fmt) => [
            'label' => $label,
            'value' => ! empty($metric['empty']) ? '—' : $fmt($metric['value']),
            'raw' => ! empty($metric['empty']) ? null : $metric['value'],
            'hint' => ! empty($metric['empty']) ? 'no data' : ($metric['delta'] === null ? 'new this period' : ($metric['delta'] >= 0 ? '+' : '') . $metric['delta'] . '% vs previous period'),
        ];
        $trend = function (string $title, array $trend, bool $isMoney = false) {
            $rows = [];
            foreach ($trend['labels'] as $i => $label) {
                $row = [$label];
                foreach ($trend['series'] as $s) {
                    $row[] = $isMoney ? round((float) $s['data'][$i], 2) : (int) $s['data'][$i];
                }
                $rows[] = $row;
            }

            return [
                'title' => $title,
                'header' => array_merge(['Period'], array_column($trend['series'], 'name')),
                'rows' => $rows,
                'align' => array_merge(['left'], array_fill(0, count($trend['series']), 'right')),
            ];
        };

        $base = [
            'title' => 'Analytics · ' . ucfirst($tab),
            'subtitle' => $this->org->name . ' · ' . $range['label'] . ' (' . \App\Support\Regional::format($range['from'], 'M j, Y') . ' – ' . \App\Support\Regional::format($range['to'], 'M j, Y') . ')',
            'orientation' => 'portrait',
        ];

        switch ($tab) {
            case 'users':
                $d = $this->users();
                $e = $d['engagement'];

                return $base + [
                    'kpis' => [
                        ['label' => 'Students', 'value' => number_format($e['students']), 'raw' => $e['students']],
                        ['label' => 'Learning in last 30 days', 'value' => number_format($e['active_30d']), 'raw' => $e['active_30d']],
                        ['label' => 'Quiet for 30+ days', 'value' => number_format($e['inactive_30d']), 'raw' => $e['inactive_30d']],
                        ['label' => 'Never enrolled', 'value' => number_format($e['never_enrolled']), 'raw' => $e['never_enrolled']],
                    ],
                    'sections' => [
                        ['title' => 'Users by role', 'header' => ['Role', 'Total', 'Active', 'Deactivated', 'New this period'],
                            'rows' => array_map(fn ($r) => [$r['role'], $r['total'], $r['active'], $r['inactive'], $r['new']], $d['roles']),
                            'align' => ['left', 'right', 'right', 'right', 'right']],
                        $trend('New users', $d['signups']),
                        $trend('Active learners', $d['active']),
                        ['title' => 'Most engaged students', 'header' => ['Student', 'Email', 'Minutes', 'Lessons completed'],
                            'rows' => $d['top_learners']->map(fn ($s) => [$s->name, $s->email, (int) round($s->seconds / 60), (int) $s->lessons_done])->all(),
                            'align' => ['left', 'left', 'right', 'right']],
                    ],
                ];

            case 'courses':
                $d = $this->courses();

                return array_merge($base, ['orientation' => 'landscape']) + [
                    'kpis' => [
                        ['label' => 'Courses', 'value' => (string) $d['rows']->count(), 'raw' => $d['rows']->count()],
                        ['label' => 'Published', 'value' => (string) $d['status']['published'], 'raw' => $d['status']['published']],
                        ['label' => 'Draft', 'value' => (string) $d['status']['draft'], 'raw' => $d['status']['draft']],
                        ['label' => 'Archived', 'value' => (string) $d['status']['archived'], 'raw' => $d['status']['archived']],
                    ],
                    'sections' => [[
                        'title' => 'Course performance',
                        'header' => ['Course', 'Status', 'Teacher', 'Enrolled (period)', 'Completed (period)', 'Students', 'Completion %', 'Avg progress %', 'Quiz avg %', 'Assignment avg %', 'Dropped', 'Revenue (period)'],
                        'rows' => $d['rows']->map(fn ($r) => [
                            $r['title'], ucfirst($r['status']), $r['teacher'], $r['period_enrollments'], $r['period_completions'], $r['students'],
                            $pct($r['completion_rate']), $pct($r['avg_progress']), $pct($r['quiz_score']), $pct($r['assignment_score']), $r['dropped'], round($r['period_revenue'], 2),
                        ])->all(),
                        'align' => ['left', 'left', 'left', 'right', 'right', 'right', 'right', 'right', 'right', 'right', 'right', 'right'],
                        'bar' => 7,
                    ]],
                ];

            case 'enrollments':
                $d = $this->enrollmentsReport();
                $p = $d['period'];

                return $base + [
                    'kpis' => [
                        ['label' => 'Enrollments', 'value' => number_format($p['enrollments']), 'raw' => $p['enrollments']],
                        ['label' => 'Completions', 'value' => number_format($p['completions']), 'raw' => $p['completions']],
                        ['label' => 'Self-enrolled', 'value' => number_format($p['self']), 'raw' => $p['self']],
                        ['label' => 'Avg days to complete', 'value' => $p['avg_days_to_complete'] !== null ? $p['avg_days_to_complete'] . ' days' : '—', 'raw' => $p['avg_days_to_complete']],
                    ],
                    'sections' => [
                        $trend('Enrollment trend', $d['trend']),
                        ['title' => 'Enrollments by course (period)', 'header' => ['Course', 'Enrollments'],
                            'rows' => $d['by_course']->map(fn ($c) => [$c->title, (int) $c->period_enrollments])->all(), 'align' => ['left', 'right']],
                        ['title' => 'All enrollments by status', 'header' => ['Status', 'Enrollments'], 'align' => ['left', 'right'],
                            'rows' => [['Active', $d['status']['active']], ['Completed', $d['status']['completed']], ['Dropped', $d['status']['dropped']], ['Total', $d['status']['total']]]],
                    ],
                ];

            case 'revenue':
                $d = $this->revenue();

                return $base + [
                    'kpis' => [
                        ['label' => 'Revenue this period', 'value' => $money($d['total']), 'raw' => $d['total'],
                            'hint' => $d['delta'] === null ? 'new this period' : ($d['delta'] >= 0 ? '+' : '') . $d['delta'] . '% vs previous period'],
                        ['label' => 'Paid enrollments', 'value' => number_format($d['paid_enrollments']), 'raw' => $d['paid_enrollments']],
                        ['label' => 'Average per enrollment', 'value' => $money($d['average']), 'raw' => $d['average']],
                        ['label' => 'All-time revenue', 'value' => $money($d['all_time']), 'raw' => $d['all_time']],
                    ],
                    'sections' => [
                        $trend('Revenue (' . $currency . ')', $d['trend'], true),
                        ['title' => 'Revenue by course', 'header' => ['Course', 'Current price', 'Paid enrollments', 'Revenue (period)', 'Revenue (all time)'],
                            'rows' => $d['by_course']->map(fn ($c) => [$c->title, round((float) $c->price, 2), (int) $c->paid_enrollments, round((float) $c->period_revenue, 2), round((float) $c->total_revenue, 2)])->all(),
                            'align' => ['left', 'right', 'right', 'right', 'right'],
                            'note' => 'Amounts in ' . $currency . '. Revenue is the amount recorded on each enrollment.'],
                    ],
                ];

            default:
                $d = $this->overview();
                $k = $d['kpis'];
                $t = $d['totals'];

                return $base + [
                    'kpis' => [
                        $kpi('New students', $k['new_students'], $num),
                        $kpi('Enrollments', $k['enrollments'], $num),
                        $kpi('Completions', $k['completions'], $num),
                        $kpi('Active learners', $k['active_learners'], $num),
                        $kpi('Revenue', $k['revenue'], $money),
                        $kpi('Avg quiz score', $k['avg_score'], fn ($v) => $pct($v) . '%'),
                        ['label' => 'Users (all time)', 'value' => number_format($t['users']), 'raw' => $t['users']],
                        ['label' => 'Certificates issued', 'value' => number_format($t['certificates']), 'raw' => $t['certificates']],
                    ],
                    'sections' => [
                        $trend('Enrollments & completions', $d['trend']),
                        ['title' => 'Top courses this period', 'header' => ['Course', 'Enrollments', 'Completions'],
                            'rows' => $d['top_courses']->map(fn ($c) => [$c->title, (int) $c->period_enrollments, (int) $c->period_completions])->all(),
                            'align' => ['left', 'right', 'right']],
                    ],
                ];
        }
    }

    /* ==================== CSV ==================== */

    /** @return array{0: array<int,string>, 1: array<int,array<int,mixed>>} */
    public function csv(string $tab): array
    {
        $range = $this->range();
        $labels = $this->labels();

        $trendRows = function (array $trend) use ($labels) {
            $rows = [];
            foreach ($labels as $i => $label) {
                $row = [$label];
                foreach ($trend['series'] as $s) {
                    $row[] = $s['data'][$i];
                }
                $rows[] = $row;
            }

            return [array_merge(['Period'], array_column($trend['series'], 'name')), $rows];
        };

        return match ($tab) {
            'users' => $trendRows($this->users()['signups']),
            'courses' => [
                ['Course', 'Status', 'Teacher', 'Lessons', 'Enrollments (period)', 'Completions (period)', 'Students', 'Completed', 'Dropped', 'Completion rate %', 'Avg progress %', 'Avg quiz %', 'Avg assignment %', 'Revenue (period)', 'Revenue (total)'],
                $this->courses()['rows']->map(fn ($r) => [
                    $r['title'], $r['status'], $r['teacher'], $r['lessons'], $r['period_enrollments'], $r['period_completions'],
                    $r['students'], $r['completed'], $r['dropped'], $r['completion_rate'], $r['avg_progress'],
                    $r['quiz_score'], $r['assignment_score'], $r['period_revenue'], $r['total_revenue'],
                ])->all(),
            ],
            'enrollments' => $trendRows($this->enrollmentsReport()['trend']),
            'revenue' => $trendRows($this->revenue()['trend']),
            default => $trendRows($this->overview()['trend']),
        };
    }
}
