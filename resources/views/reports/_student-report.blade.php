{{--
    One student's learning report. Used by the student ("My Progress") and by staff.
    Needs $data (StudentReportService::report), $student, $staffView (bool), $exportUrl.
--}}
@php
    $s = $data['summary'];
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . '%';
    $dur = fn ($sec) => \App\Services\StudentReportService::duration((int) $sec);
    $statusColor = fn ($st) => match ($st) {
        'completed' => 'bg-green-100 text-green-800',
        'dropped' => 'bg-gray-100 text-gray-600',
        default => 'bg-blue-100 text-blue-800',
    };
    $courseUrl = fn ($c) => $staffView
        ? route('admin.courses.students.show', [$c['course_id'], $student->id])
        : route('student.courses.show', $c['course_id']);
@endphp
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
        <div>
            @if($staffView)
                <nav class="no-print text-sm text-gray-500 mb-1"><a href="{{ route('admin.reports.index') }}" class="hover:text-primary-600">Reports</a> / Student</nav>
            @endif
            <h2 class="text-3xl font-bold text-gray-900">{{ $staffView ? $student->name : 'My Progress' }}</h2>
            <p class="mt-1 text-sm text-gray-600">
                {{ $staffView ? $student->email : 'Your courses, quiz results, time spent and certificates.' }}
                @if($staffView && ! auth()->user()->isOrgAdmin())<span class="text-gray-400">· showing the courses you teach</span>@endif
            </p>
            <p class="print-only text-xs text-gray-500">Learning report · {{ $student->name }} · printed {{ \App\Support\Regional::format(now(), 'M j, Y g:i A') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($staffView)
                <a href="{{ route('messages.create', ['to' => $student->id]) }}" class="no-print px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Message</a>
            @endif
            @include('partials.export-menu', ['url' => $exportUrl, 'formats' => ['pdf', 'xlsx']])
        </div>
    </div>

    <!-- Summary -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @foreach([
            ['Courses', $s['courses'], $s['completed'] . ' completed · ' . $s['in_progress'] . ' in progress'],
            ['Average progress', $pct($s['avg_progress']), $staffView ? 'across these courses' : 'across your courses'],
            ['Time learning', $dur($s['seconds']), $s['lessons_done'] . ' lessons completed'],
            ['Certificates', $s['certificates'], 'earned'],
            ['Quizzes taken', $s['quizzes_taken'], $s['quizzes_passed'] . ' passed'],
            ['Quiz average', $pct($s['quiz_avg']), 'all graded attempts'],
            ['Best-score average', $pct($s['quiz_best_avg']), 'best attempt per quiz'],
            ['Assignment average', $pct($s['assignment_avg']), 'graded work'],
        ] as [$label, $value, $hint])
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <p class="text-sm text-gray-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $value }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
        </div>
        @endforeach
    </div>

    <!-- Courses -->
    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100"><h3 class="text-base font-semibold text-gray-900">Course progress</h3></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="text-xs font-medium text-gray-500 uppercase">
                        <th class="px-6 py-2 text-left">Course</th>
                        <th class="px-4 py-2 text-left w-48">Progress</th>
                        <th class="px-4 py-2 text-right">Lessons</th>
                        <th class="px-4 py-2 text-right">Time</th>
                        <th class="px-4 py-2 text-right">Quiz avg</th>
                        <th class="px-4 py-2 text-left">Last active</th>
                        <th class="px-4 py-2 text-left">Certificate</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($data['courses'] as $c)
                    <tr>
                        <td class="px-6 py-3 min-w-[13rem]">
                            <a href="{{ $courseUrl($c) }}" class="font-medium text-gray-900 hover:text-primary-700">{{ $c['title'] }}</a>
                            <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-gray-500">
                                <span class="px-2 py-0.5 rounded-full font-semibold {{ $statusColor($c['status']) }}">{{ ucfirst($c['status']) }}</span>
                                @if($c['teacher'])<span>{{ $c['teacher'] }}</span>@endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2 min-w-[9rem]">
                                <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden" aria-hidden="true"><div class="h-2 bg-[#257de0] rounded-full" style="width: {{ $c['progress'] }}%"></div></div>
                                <span class="tabular-nums text-gray-900 font-medium w-11 text-right">{{ $pct($c['progress']) }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700 whitespace-nowrap">{{ $c['lessons_done'] }}/{{ $c['lessons_total'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700 whitespace-nowrap">{{ $dur($c['seconds']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $pct($c['quiz_avg']) }}</td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ $c['last_active']?->diffForHumans() ?? 'Not started' }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if($c['certificate'])
                                @if($staffView)
                                    <span class="text-green-700 font-medium">{{ $c['certificate']->certificate_number }}</span>
                                @else
                                    <a href="{{ route('student.certificates.show', $c['certificate']) }}" class="text-green-700 font-medium hover:underline">View</a>
                                @endif
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-6 py-12 text-center text-gray-500">
                        {{ $staffView ? 'No courses to show.' : "You haven't enrolled in a course yet." }}
                        @unless($staffView)<a href="{{ route('student.courses.index') }}" class="ml-1 text-primary-600 hover:underline">Browse courses</a>@endunless
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <!-- Charts -->
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        @include('orgadmin.analytics._chart', ['title' => 'Lessons completed per week', 'chart' => $data['weekly'], 'type' => 'bar', 'subtitle' => 'Last 12 weeks'])
        @include('orgadmin.analytics._chart', ['title' => 'Time spent per course', 'chart' => $data['time_by_course'], 'type' => 'bar', 'subtitle' => 'Minutes, all time'])
    </div>

    <!-- Quiz performance -->
    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">Quiz performance</h3>
                    <p class="text-xs text-gray-500">Best and latest score for every quiz {{ $staffView ? 'the student has' : "you've" }} taken.</p>
                </div>
                @unless($staffView)
                    <a href="{{ route('quizzes.history') }}" class="no-print shrink-0 text-sm font-medium text-primary-600 hover:underline">All attempts</a>
                @endunless
            </div>
        </div>
        @if($data['quizzes']->isEmpty())
            <p class="px-6 py-10 text-center text-sm text-gray-500">No quizzes taken yet.</p>
        @else
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr class="text-xs font-medium text-gray-500 uppercase">
                        <th class="px-6 py-2 text-left">Quiz</th>
                        <th class="px-4 py-2 text-right">Attempts</th>
                        <th class="px-4 py-2 text-right">Best</th>
                        <th class="px-4 py-2 text-right">Latest</th>
                        <th class="px-4 py-2 text-right">Pass mark</th>
                        <th class="px-4 py-2 text-left">Result</th>
                        <th class="px-4 py-2 text-left">Last attempt</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($data['quizzes'] as $q)
                    <tr>
                        <td class="px-6 py-3 min-w-[13rem]">
                            <p class="font-medium text-gray-900">{{ $q['title'] }}</p>
                            <p class="text-xs text-gray-500">{{ $q['course'] }}{{ $q['final'] ? ' · final assessment' : '' }}</p>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $q['attempts'] }}</td>
                        <td class="px-4 py-3 text-right tabular-nums font-semibold text-gray-900">{{ $pct($q['best']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $pct($q['latest']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-gray-500">{{ $q['passing_score'] }}%</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if($q['passed'])
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-800">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>Passed
                                </span>
                            @elseif($q['pending'] && $q['best'] === null)
                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Being graded</span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12"/></svg>Not yet passed
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ \App\Support\Regional::format($q['last_at'], 'M j, Y') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>

    @if(count($data['score_trend']['labels']) >= 2)
        @include('orgadmin.analytics._chart', ['title' => 'Quiz scores over time', 'chart' => $data['score_trend'], 'subtitle' => 'Last ' . count($data['score_trend']['labels']) . ' graded attempts'])
    @endif

    <!-- Assignments -->
    @if($data['assignments']->isNotEmpty())
    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100"><h3 class="text-base font-semibold text-gray-900">Assignments</h3></div>
        <ul class="divide-y divide-gray-100">
            @foreach($data['assignments'] as $a)
            <li class="px-6 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="font-medium text-gray-900 truncate">{{ $a->assignment?->title }}</p>
                    <p class="text-xs text-gray-500">{{ $a->assignment?->course?->title }} · submitted {{ \App\Support\Regional::format($a->submitted_at, 'M j, Y') }}@if($a->is_late) · <span class="text-red-600">late</span>@endif</p>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $a->status_color }}">{{ $a->status_label }}</span>
                    <span class="font-semibold tabular-nums text-gray-900">{{ $a->score_label ?? '' }}</span>
                </div>
            </li>
            @endforeach
        </ul>
    </section>
    @endif

    <!-- Certificates -->
    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100"><h3 class="text-base font-semibold text-gray-900">Certificates earned</h3></div>
        @if($data['certificates']->isEmpty())
            <p class="px-6 py-10 text-center text-sm text-gray-500">{{ $staffView ? 'No certificates yet.' : 'No certificates yet. Complete a course to earn one.' }}</p>
        @else
        <ul class="divide-y divide-gray-100">
            @foreach($data['certificates'] as $cert)
            <li class="px-6 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="font-medium text-gray-900">{{ $cert->course?->title }}</p>
                    <p class="text-xs text-gray-500">{{ $cert->certificate_number }} · issued {{ \App\Support\Regional::format($cert->issued_at, 'M j, Y') }}@if($cert->score !== null) · score {{ $pct($cert->score) }}@endif</p>
                </div>
                @unless($staffView)
                <div class="no-print flex gap-3 text-sm">
                    <a href="{{ route('student.certificates.show', $cert) }}" class="font-medium text-primary-600 hover:underline">View</a>
                    <a href="{{ route('student.certificates.download', $cert) }}" class="font-medium text-primary-600 hover:underline">Download PDF</a>
                </div>
                @endunless
            </li>
            @endforeach
        </ul>
        @endif
    </section>
</div>
