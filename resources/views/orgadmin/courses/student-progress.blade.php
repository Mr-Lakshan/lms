@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', $student->name . ' - ' . $course->title)

@section('content')
@php
    $pct = (int) round((float) $enrollment->progress_percentage);
    $byChapter = $items->where('type', 'lesson')->groupBy(fn ($i) => $i['chapter']->id);
    $courseQuizzes = $items->where('type', 'quiz');
    $attemptsByQuiz = $attempts->groupBy('quiz_id');
    $fmt = fn ($s) => \App\Services\ProgressService::formatDuration((int) $s);
@endphp
<div class="max-w-6xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500">
        <a href="{{ route('admin.courses.index') }}" class="hover:text-primary-600">Courses</a>
        <span class="mx-2">/</span>
        <a href="{{ route('admin.courses.students', $course) }}" class="hover:text-primary-600">{{ $course->title }}</a>
        <span class="mx-2">/</span>
        <span class="text-gray-700 font-medium">{{ $student->name }}</span>
    </nav>

    <!-- Summary -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-6">
            <div class="flex items-center gap-4">
                @if($student->avatar_url)
                    <img loading="lazy" decoding="async" src="{{ $student->avatar_url }}" alt="" class="h-14 w-14 rounded-full object-cover">
                @else
                    <div class="h-14 w-14 rounded-full bg-primary-500 flex items-center justify-center text-white font-semibold">{{ $student->initials }}</div>
                @endif
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">{{ $student->name }}</h1>
                    <p class="text-sm text-gray-500">{{ $student->email }} · <a href="{{ route('admin.reports.student', $student) }}" class="text-primary-600 hover:underline">Learning report (all courses)</a></p>
                    <p class="text-xs text-gray-500 mt-1">
                        Enrolled {{ \App\Support\Regional::format($enrollment->enrolled_at, 'M j, Y') }}
                        @if($enrollment->last_accessed_at) · last active {{ $enrollment->last_accessed_at->diffForHumans() }} @else · not started yet @endif
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <a href="{{ route('messages.create', ['to' => $student->id, 'course' => $course->id]) }}" class="px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">Send message</a>
            </div>
        </div>

        <div class="mt-6 grid grid-cols-2 md:grid-cols-5 gap-4">
            <div>
                <p class="text-xs text-gray-500">Progress</p>
                <p class="text-xl font-semibold text-gray-900">{{ $pct }}%</p>
                <div class="mt-1 h-1.5 bg-gray-100 rounded-full overflow-hidden"><div class="h-full {{ $enrollment->isCompleted() ? 'bg-green-600' : 'bg-primary-600' }}" style="width: {{ $pct }}%"></div></div>
            </div>
            <div><p class="text-xs text-gray-500">Status</p><p class="text-xl font-semibold text-gray-900">{{ ucfirst($enrollment->status) }}</p></div>
            <div><p class="text-xs text-gray-500">Items done</p><p class="text-xl font-semibold text-gray-900">{{ count(array_filter($status)) }} / {{ count($status) }}</p></div>
            <div><p class="text-xs text-gray-500">Time spent</p><p class="text-xl font-semibold text-gray-900">{{ $timeSpent }}</p></div>
            <div>
                <p class="text-xs text-gray-500">Certificate</p>
                <p class="text-sm font-semibold {{ $certificate ? 'text-amber-700' : 'text-gray-400' }}">{{ $certificate ? $certificate->certificate_number : 'Not yet' }}</p>
                @if($certificate)<p class="text-xs text-gray-500">{{ \App\Support\Regional::format($certificate->issued_at, 'M j, Y') }}</p>@endif
            </div>
        </div>
    </div>

    <!-- Lessons -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100"><h2 class="text-lg font-semibold text-gray-900">Lessons</h2></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Lesson</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">First opened</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Time spent</th>
                    </tr>
                </thead>
                @foreach($byChapter as $chapterItems)
                <tbody class="divide-y divide-gray-100 border-t border-gray-200">
                    <tr class="bg-gray-50/60"><td colspan="4" class="px-4 py-2 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $chapterItems->first()['chapter']->title }}</td></tr>
                    @foreach($chapterItems as $item)
                    @php $lesson = $item['model']; $row = $lessonRows[$lesson->id] ?? null; $done = $status[$item['key']] ?? false; @endphp
                    <tr>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.lessons.preview', $lesson) }}" target="_blank" class="text-gray-900 hover:text-primary-600">{{ $lesson->title }}</a>
                            <span class="ml-1 text-xs text-gray-400">{{ $lesson->type_label }}</span>
                        </td>
                        <td class="px-4 py-3">
                            @if($done)
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">Completed {{ \App\Support\Regional::format($row?->completed_at, 'M j') }}</span>
                            @elseif($row)
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">In progress</span>
                            @else
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">Not started</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ \App\Support\Regional::format($row?->started_at, 'M j, Y g:i A') ?? '—' }}</td>
                        <td class="px-4 py-3 text-right text-gray-700">{{ $row ? $fmt($row->time_spent_seconds) : '—' }}</td>
                    </tr>
                    @endforeach
                </tbody>
                @endforeach
                @if($courseQuizzes->count())
                <tbody class="divide-y divide-gray-100 border-t border-gray-200">
                    <tr class="bg-gray-50/60"><td colspan="4" class="px-4 py-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Final assessment</td></tr>
                    @foreach($courseQuizzes as $item)
                    <tr>
                        <td class="px-4 py-3 text-gray-900">{{ $item['model']->title }}</td>
                        <td class="px-4 py-3">
                            @if($status[$item['key']] ?? false)
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">Passed</span>
                            @elseif(isset($attemptsByQuiz[$item['model']->id]))
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Attempted</span>
                            @else
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">Not started</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">—</td>
                        <td class="px-4 py-3 text-right text-gray-700">—</td>
                    </tr>
                    @endforeach
                </tbody>
                @endif
            </table>
        </div>
    </div>

    <!-- Quiz attempts -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100"><h2 class="text-lg font-semibold text-gray-900">Quiz results</h2></div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Quiz</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Attempt</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Score</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Result</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($attempts as $attempt)
                    <tr>
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $attempt->quiz->title ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-600">#{{ $attempt->attempt_number }}</td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ \App\Support\Regional::format(($attempt->completed_at ?? $attempt->started_at), 'M j, Y g:i A') }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-900">{{ $attempt->isInProgress() ? '—' : rtrim(rtrim(number_format((float) $attempt->percentage, 1), '0'), '.') . '%' }}</td>
                        <td class="px-4 py-3">
                            @if($attempt->isInProgress())
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">In progress</span>
                            @elseif($attempt->isPendingReview())
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Awaiting review</span>
                            @elseif($attempt->passed)
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">Passed</span>
                            @else
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800">Not passed</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            @unless($attempt->isInProgress())
                            <a href="{{ route('admin.grading.show', $attempt) }}" class="text-primary-600 hover:underline font-medium">{{ $attempt->isPendingReview() ? 'Grade' : 'Review' }}</a>
                            @endunless
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No quiz attempts yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Assignments -->
    @if($submissions->isNotEmpty())
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100"><h2 class="text-lg font-semibold text-gray-900">Assignments</h2></div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Assignment</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Submitted</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Score</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($submissions as $submission)
                    <tr>
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $submission->assignment->title }}</td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                            {{ \App\Support\Regional::format($submission->submitted_at, 'M j, Y g:i A') }}
                            @if($submission->is_late)<span class="ml-1 text-xs font-semibold text-red-600">Late</span>@endif
                        </td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-900">{{ $submission->score_label ?? '—' }}</td>
                        <td class="px-4 py-3"><span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $submission->status_color }}">{{ $submission->status_label }}</span></td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.assignments.submissions.show', $submission) }}" class="text-primary-600 hover:underline font-medium">{{ $submission->isSubmitted() ? 'Grade' : 'View' }}</a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection
