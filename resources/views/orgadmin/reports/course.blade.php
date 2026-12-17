@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Report - ' . $course->title)

@section('content')
@php
    $k = $data['kpis'];
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . '%';
    $dur = fn ($s) => $s <= 0 ? '—' : ($s >= 3600 ? floor($s / 3600) . 'h ' . round(($s % 3600) / 60) . 'm' : max(1, round($s / 60)) . ' min');
    $typeLabel = config('lms.lesson_types');
@endphp
<div class="space-y-6">
    @include('orgadmin.reports._header', ['active' => 'course'])

    <!-- KPIs -->
    <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-8 gap-4">
        @foreach([
            ['Students', number_format($k['students']), $k['dropped'] ? $k['dropped'] . ' dropped' : 'enrolled'],
            ['Completion', $pct($k['completion_rate']), $k['completed'] . ' completed'],
            ['Avg progress', $pct($k['avg_progress']), 'per student'],
            ['Avg time', $dur($k['avg_time_seconds']), 'per student'],
            ['Quiz average', $pct($k['quiz_avg']), 'graded attempts'],
            ['Quiz pass rate', $pct($k['quiz_pass_rate']), 'graded attempts'],
            ['Assignment avg', $pct($k['assignment_avg']), 'graded work'],
            ['Certificates', number_format($k['certificates']), 'issued'],
        ] as [$label, $value, $hint])
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <p class="text-sm text-gray-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $value }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
        </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        @include('orgadmin.analytics._chart', ['title' => 'Enrollments & completions', 'chart' => $data['trend'], 'subtitle' => $k['period_enrollments'] . ' enrolled, ' . $k['period_completions'] . ' completed in this period'])
        @include('orgadmin.analytics._chart', ['title' => 'Active learners', 'chart' => $data['active'], 'subtitle' => 'Students who opened a lesson, per ' . $range['granularity']])
    </div>

    <!-- Lesson funnel -->
    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <h3 class="text-base font-semibold text-gray-900">Lesson by lesson</h3>
            <p class="text-xs text-gray-500">How far students get, all-time. A big drop shows where students get stuck or stop.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="text-xs font-medium text-gray-500 uppercase">
                        <th class="px-6 py-2 text-left">Lesson</th>
                        <th class="px-4 py-2 text-right">Opened</th>
                        <th class="px-4 py-2 text-right">Completed</th>
                        <th class="px-4 py-2 text-left w-56">Completion of students</th>
                        <th class="px-4 py-2 text-right">Avg time</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @php $chapter = null; @endphp
                    @forelse($data['lessons'] as $l)
                        @if($l['chapter'] !== $chapter)
                            @php $chapter = $l['chapter']; @endphp
                            <tr class="bg-gray-50"><td colspan="5" class="px-6 py-2 text-xs font-semibold uppercase tracking-wide text-gray-600">{{ $chapter }}</td></tr>
                        @endif
                        <tr class="{{ $l['biggest_drop'] ? 'bg-amber-50' : '' }}">
                            <td class="px-6 py-3">
                                <span class="text-gray-400 tabular-nums mr-2">{{ $l['position'] }}.</span>
                                <span class="text-gray-900">{{ $l['title'] }}</span>
                                <span class="ml-1 text-xs text-gray-500">{{ $typeLabel[$l['type']] ?? ucfirst($l['type']) }}</span>
                                @if($l['biggest_drop'])
                                    <span class="ml-2 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                        <svg class="w-3 h-3" viewBox="0 0 12 12" fill="currentColor" aria-hidden="true"><path d="M6 10L2 4h8z"/></svg>
                                        Biggest drop (−{{ $l['drop'] }} pts)
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $l['started'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums font-semibold text-gray-900">{{ $l['completed'] }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2 min-w-[9rem]">
                                    <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden" aria-hidden="true">
                                        <div class="h-2 bg-[#257de0] rounded-full" style="width: {{ $l['completion_rate'] }}%"></div>
                                    </div>
                                    <span class="tabular-nums text-gray-700 w-12 text-right">{{ $pct($l['completion_rate']) }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $dur($l['avg_seconds']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-10 text-center text-gray-500">This course has no published lessons yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <!-- Quizzes -->
    @if($data['quizzes']->isNotEmpty())
    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <h3 class="text-base font-semibold text-gray-900">Quiz results</h3>
            <p class="text-xs text-gray-500">Scores and pass/fail across all graded attempts.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="text-xs font-medium text-gray-500 uppercase">
                        <th class="px-6 py-2 text-left">Quiz</th>
                        <th class="px-4 py-2 text-right">Students</th>
                        <th class="px-4 py-2 text-right">Attempts</th>
                        <th class="px-4 py-2 text-right">Average</th>
                        <th class="px-4 py-2 text-right">Lowest – highest</th>
                        <th class="px-4 py-2 text-right">Pass rate</th>
                        <th class="px-4 py-2 text-right">Passed / not yet</th>
                        <th class="px-4 py-2 text-right">To grade</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($data['quizzes'] as $q)
                    <tr>
                        <td class="px-6 py-3">
                            <p class="font-medium text-gray-900">{{ $q['quiz']->title }}</p>
                            <p class="text-xs text-gray-500">{{ $q['quiz']->lesson ? 'Lesson quiz · ' . $q['quiz']->lesson->title : 'Final assessment' }} · {{ $q['quiz']->questions_count }} questions · pass {{ $q['quiz']->passing_score }}%@unless($q['quiz']->is_published) · draft @endunless</p>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $q['students'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $q['attempts'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums font-semibold text-gray-900">{{ $pct($q['average']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700 whitespace-nowrap">{{ $q['lowest'] !== null ? $pct($q['lowest']) . ' – ' . $pct($q['highest']) : '—' }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $pct($q['pass_rate']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">
                            <span class="text-green-700 font-medium">{{ $q['students_passed'] }}</span>
                            <span class="text-gray-400">/</span>
                            <span class="{{ $q['students_not_passed'] ? 'text-red-700 font-medium' : 'text-gray-700' }}">{{ $q['students_not_passed'] }}</span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($q['pending'])
                                <a href="{{ route('admin.grading.index', ['quiz' => $q['quiz']->id]) }}" class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">{{ $q['pending'] }}</a>
                            @else
                                <span class="text-gray-400">0</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
    @endif

    <!-- Hardest questions -->
    @if($data['questions']->isNotEmpty())
    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <h3 class="text-base font-semibold text-gray-900">Questions students find hardest</h3>
            <p class="text-xs text-gray-500">Lowest average score (questions with 3+ graded answers). Worth revisiting in a lesson or rewording.</p>
        </div>
        <ul class="divide-y divide-gray-100">
            @foreach($data['questions'] as $q)
            <li class="px-6 py-3 flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-sm text-gray-900">{{ \Illuminate\Support\Str::limit(strip_tags($q->question_text), 160) }}</p>
                    <p class="text-xs text-gray-500">{{ $q->quiz_title }} · {{ str_replace('_', ' ', $q->type) }} · {{ $q->answers }} answers</p>
                </div>
                <div class="shrink-0 text-right">
                    <p class="text-lg font-semibold tabular-nums {{ $q->score < 50 ? 'text-red-700' : 'text-gray-900' }}">{{ $pct($q->score) }}</p>
                    <p class="text-xs text-gray-500">avg score</p>
                </div>
            </li>
            @endforeach
        </ul>
    </section>
    @endif

    <!-- Assignments -->
    @if($data['assignments']->isNotEmpty())
    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100"><h3 class="text-base font-semibold text-gray-900">Assignment results</h3></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="text-xs font-medium text-gray-500 uppercase">
                        <th class="px-6 py-2 text-left">Assignment</th>
                        <th class="px-4 py-2 text-right">Submitted</th>
                        <th class="px-4 py-2 text-right">Missing</th>
                        <th class="px-4 py-2 text-right">Late</th>
                        <th class="px-4 py-2 text-right">Average</th>
                        <th class="px-4 py-2 text-right">Pass rate</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($data['assignments'] as $row)
                    <tr>
                        <td class="px-6 py-3">
                            <p class="font-medium text-gray-900">{{ $row['assignment']->title }}</p>
                            <p class="text-xs text-gray-500">{{ $row['assignment']->due_at ? 'Due ' . \App\Support\Regional::format($row['assignment']->due_at, 'M j, g:i A') : 'No deadline' }} · {{ $row['assignment']->max_marks }} marks</p>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $row['submitted'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums {{ $row['missing'] && $row['assignment']->isPastDue() ? 'text-red-700 font-semibold' : 'text-gray-700' }}">{{ $row['missing'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $row['late'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums font-semibold text-gray-900">{{ $row['graded'] ? $pct($row['average']) : '—' }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $row['graded'] ? $pct($row['pass_rate']) : '—' }}</td>
                        <td class="px-4 py-3 text-right"><a href="{{ route('admin.assignments.index', ['assignment' => $row['assignment']->id, 'status' => 'all']) }}" class="text-primary-600 hover:underline font-medium">Submissions</a></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
    @endif
</div>
@endsection

@push('scripts')
    @vite('resources/js/analytics.js')
@endpush
