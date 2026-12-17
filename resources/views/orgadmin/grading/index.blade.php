@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Grading')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Grading &amp; Attempts</h2>
            <p class="mt-2 text-sm text-gray-600">
                @if($selectedQuiz)
                    Attempts for <span class="font-medium">{{ $selectedQuiz->title }}</span>
                    · <a href="{{ route('admin.grading.index', ['status' => $status]) }}" class="text-primary-600 hover:underline">all quizzes</a>
                @else
                    Short answer and essay questions are graded here. Objective questions are marked automatically.
                @endif
            </p>
        </div>
        @include('partials.grading-tabs', ['active' => 'quizzes', 'quizPending' => $counts['completed'], 'assignmentPending' => $assignmentPending])
    </div>

    @if($quizStats)
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg shadow-sm p-5"><p class="text-sm text-gray-500">Attempts</p><p class="text-2xl font-semibold text-gray-900">{{ $quizStats['attempts'] }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-5"><p class="text-sm text-gray-500">Students</p><p class="text-2xl font-semibold text-gray-900">{{ $quizStats['students'] }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-5"><p class="text-sm text-gray-500">Average score</p><p class="text-2xl font-semibold text-gray-900">{{ $quizStats['average'] }}%</p></div>
        <div class="bg-white rounded-lg shadow-sm p-5"><p class="text-sm text-gray-500">Pass rate</p><p class="text-2xl font-semibold text-gray-900">{{ $quizStats['pass_rate'] }}%</p></div>
    </div>
    @endif

    <!-- Status tabs -->
    <div class="flex flex-wrap gap-2">
        @foreach(['completed' => 'Awaiting review', 'graded' => 'Graded', 'all' => 'All submitted', 'in_progress' => 'In progress'] as $key => $label)
            @php $count = $key === 'all' ? $counts['completed'] + $counts['graded'] : ($counts[$key] ?? null); @endphp
            <a href="{{ route('admin.grading.index', array_filter(['status' => $key, 'quiz' => request('quiz'), 'course' => request('course'), 'q' => request('q')])) }}"
                class="px-4 py-2 rounded-lg text-sm font-medium {{ $status === $key ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}">
                {{ $label }} @if(!is_null($count))<span class="ml-1 opacity-75">({{ $count }})</span>@endif
            </a>
        @endforeach
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <form method="GET" action="{{ route('admin.grading.index') }}" class="p-4 border-b border-gray-100 flex flex-col sm:flex-row gap-3">
            <input type="hidden" name="status" value="{{ $status }}">
            @if(request('quiz'))<input type="hidden" name="quiz" value="{{ request('quiz') }}">@endif
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search student name or email…" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <select name="course" class="pl-3 pr-10 py-2 border border-gray-300 rounded-lg text-sm">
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
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Quiz</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Submitted</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Score</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($attempts as $attempt)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-900">{{ $attempt->user->name ?? 'Deleted user' }}</p>
                            <p class="text-xs text-gray-500">{{ $attempt->user->email ?? '' }}</p>
                        </td>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.grading.index', ['status' => $status, 'quiz' => $attempt->quiz_id]) }}" class="font-medium text-gray-900 hover:text-primary-600">{{ $attempt->quiz->title ?? '—' }}</a>
                            <p class="text-xs text-gray-500">{{ $attempt->quiz?->course?->title }} · attempt #{{ $attempt->attempt_number }}</p>
                        </td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">
                            {{ \App\Support\Regional::format($attempt->completed_at, 'M j, Y g:i A') ?? 'Started ' . $attempt->started_at?->diffForHumans() }}
                        </td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-900 whitespace-nowrap">
                            @if($attempt->isInProgress()) — @else {{ $attempt->score }}/{{ $attempt->max_score }} <span class="text-gray-500 font-normal">({{ rtrim(rtrim(number_format((float) $attempt->percentage, 1), '0'), '.') }}%)</span> @endif
                        </td>
                        <td class="px-4 py-3">
                            @if($attempt->isPendingReview())
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Awaiting review</span>
                            @elseif($attempt->isInProgress())
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">In progress</span>
                            @elseif($attempt->passed)
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">Passed</span>
                            @else
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800">Not passed</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @unless($attempt->isInProgress())
                            <a href="{{ route('admin.grading.show', $attempt) }}" class="font-medium text-primary-600 hover:underline">
                                {{ $attempt->isPendingReview() ? 'Grade' : 'Review' }}
                            </a>
                            @endunless
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-12 text-center text-gray-500">
                            {{ $status === 'completed' ? 'Nothing waiting for review. 🎉' : 'No attempts found.' }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($attempts->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $attempts->links() }}</div>
        @endif
    </div>
</div>
@endsection
