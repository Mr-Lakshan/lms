@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Assignment grading')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Grading &amp; Attempts</h2>
            <p class="mt-2 text-sm text-gray-600">
                @if($selected)
                    Submissions for <span class="font-medium">{{ $selected->title }}</span> · {{ $selected->course->title }}
                    · <a href="{{ route('admin.lessons.assignment', $selected->lesson_id) }}" class="text-primary-600 hover:underline">settings</a>
                    · <a href="{{ route('admin.assignments.index', ['status' => $status]) }}" class="text-primary-600 hover:underline">all assignments</a>
                @else
                    Review and mark the work students hand in.
                @endif
            </p>
        </div>
        @include('partials.grading-tabs', ['active' => 'assignments', 'quizPending' => $quizPending, 'assignmentPending' => $assignmentPending])
    </div>

    @if($stats)
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
        @foreach([
            'Students' => $stats['enrolled'],
            'Submitted' => $stats['submitted'],
            'To grade' => $stats['pending'],
            'Not submitted' => $stats['missing'],
            'Average' => $stats['graded'] ? $stats['average'] . '%' : '—',
            'Pass rate' => $stats['graded'] ? $stats['pass_rate'] . '%' : '—',
        ] as $label => $value)
        <div class="bg-white rounded-lg shadow-sm p-5"><p class="text-sm text-gray-500">{{ $label }}</p><p class="text-2xl font-semibold text-gray-900">{{ $value }}</p></div>
        @endforeach
    </div>
    @endif

    <!-- Status tabs -->
    <div class="flex flex-wrap gap-2">
        @foreach(['submitted' => 'To grade', 'returned' => 'Returned', 'graded' => 'Graded', 'all' => 'All'] as $key => $label)
            <a href="{{ route('admin.assignments.index', array_filter(['status' => $key, 'assignment' => request('assignment'), 'course' => request('course'), 'q' => request('q')])) }}"
                class="px-4 py-2 rounded-lg text-sm font-medium {{ $status === $key ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}">
                {{ $label }} <span class="ml-1 opacity-75">({{ $counts[$key] }})</span>
            </a>
        @endforeach
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <form method="GET" action="{{ route('admin.assignments.index') }}" class="p-4 border-b border-gray-100 flex flex-col lg:flex-row gap-3">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search student name or email…" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <select name="assignment" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm lg:max-w-xs">
                <option value="">All assignments</option>
                @foreach($assignmentList as $a)
                    <option value="{{ $a->id }}" @selected($selected?->id === $a->id)>{{ $a->title }} · {{ $a->course->title }}{{ $a->pending_count ? " ({$a->pending_count})" : '' }}</option>
                @endforeach
            </select>
            <select name="course" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm lg:max-w-xs">
                <option value="">All courses</option>
                @foreach($courses as $c)
                    <option value="{{ $c->id }}" @selected((int) request('course') === $c->id)>{{ $c->title }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 bg-gray-800 text-white rounded-lg text-sm">Filter</button>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Student</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Assignment</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Submitted</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Score</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($submissions as $submission)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-900">{{ $submission->user->name ?? 'Deleted user' }}</div>
                            <div class="text-xs text-gray-500">{{ $submission->user->email ?? '' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="text-gray-900">{{ $submission->assignment->title }}</div>
                            <div class="text-xs text-gray-500">{{ $submission->assignment->course->title }}</div>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <div class="text-gray-700">{{ \App\Support\Regional::format($submission->submitted_at, 'M j, g:i A') }}</div>
                            <div class="text-xs text-gray-500">
                                @if($submission->is_late)<span class="text-red-600 font-medium">Late</span> · @endif
                                @if($submission->attempt > 1)Attempt {{ $submission->attempt }}@else{{ $submission->submitted_at?->diffForHumans() }}@endif
                            </div>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap"><span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $submission->status_color }}">{{ $submission->status_label }}</span></td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-900">{{ $submission->score_label ?? '—' }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('admin.assignments.submissions.show', $submission) }}" class="px-3 py-1.5 rounded-lg text-sm font-medium {{ $submission->isSubmitted() ? 'bg-primary-600 text-white hover:bg-primary-700' : 'text-primary-700 hover:bg-primary-50' }}">
                                {{ $submission->isSubmitted() ? 'Grade' : 'View' }}
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500">
                        {{ $status === 'submitted' ? 'Nothing to grade right now.' : 'No submissions here yet.' }}
                        @if($assignmentList->isEmpty())
                            <span class="block mt-1 text-xs">Add a lesson of type "Assignment" in a course's content to create one.</span>
                        @endif
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($submissions->hasPages())
            <div class="p-4 border-t border-gray-100">{{ $submissions->links() }}</div>
        @endif
    </div>

    @if($selected && $missing->isNotEmpty())
    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-semibold text-gray-900">Not submitted yet ({{ $missing->count() }})</h3>
            @if($selected->due_at)<span class="text-sm {{ $selected->isPastDue() ? 'text-red-600' : 'text-gray-500' }}">Due {{ \App\Support\Regional::format($selected->due_at, 'M j, g:i A') }}</span>@endif
        </div>
        <ul class="divide-y divide-gray-100">
            @foreach($missing as $student)
            <li class="px-6 py-3 flex items-center justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-900 truncate">{{ $student->name }}</p>
                    <p class="text-xs text-gray-500 truncate">{{ $student->email }}</p>
                </div>
                <a href="{{ route('messages.create', ['to' => $student->id, 'course' => $selected->course_id]) }}" class="shrink-0 px-3 py-1.5 text-sm font-medium text-primary-700 border border-primary-200 rounded-lg hover:bg-primary-50">Remind</a>
            </li>
            @endforeach
        </ul>
    </div>
    @endif
</div>
@endsection
