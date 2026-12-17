@extends($layout)

@section('title', 'My Quiz Attempts')

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-3xl font-bold text-gray-900">My Quiz Attempts</h2>
        <p class="mt-2 text-sm text-gray-600">
            @if($quizFilter)
                Attempts for <span class="font-medium">{{ $quizFilter->title }}</span> · <a href="{{ route('quizzes.history') }}" class="text-primary-600 hover:underline">show all</a>
            @else
                Every quiz you have taken, newest first.
            @endif
        </p>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg shadow-sm p-5"><p class="text-sm text-gray-500">Submitted</p><p class="text-2xl font-semibold text-gray-900">{{ $summary['total'] }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-5"><p class="text-sm text-gray-500">Passed</p><p class="text-2xl font-semibold text-green-700">{{ $summary['passed'] }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-5"><p class="text-sm text-gray-500">Awaiting review</p><p class="text-2xl font-semibold text-amber-700">{{ $summary['pending'] }}</p></div>
        <div class="bg-white rounded-lg shadow-sm p-5"><p class="text-sm text-gray-500">Average score</p><p class="text-2xl font-semibold text-gray-900">{{ $summary['average'] }}%</p></div>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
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
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-900">{{ $attempt->quiz->title ?? 'Deleted quiz' }}</p>
                            <p class="text-xs text-gray-500">{{ $attempt->quiz?->course?->title }}</p>
                        </td>
                        <td class="px-4 py-3 text-gray-600">#{{ $attempt->attempt_number }}</td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ \App\Support\Regional::format(($attempt->completed_at ?? $attempt->started_at), 'M j, Y g:i A') }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-900">
                            @if($attempt->isInProgress()) — @else {{ rtrim(rtrim(number_format((float) $attempt->percentage, 1), '0'), '.') }}% @endif
                        </td>
                        <td class="px-4 py-3">
                            @if($attempt->isInProgress())
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">In progress</span>
                            @elseif($attempt->isPendingReview())
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Awaiting review</span>
                            @elseif($attempt->passed)
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">Passed</span>
                            @else
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800">Not passed</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($attempt->isInProgress())
                                <a href="{{ route('quizzes.take', ['quizId' => $attempt->quiz_id]) }}" class="text-primary-600 font-medium hover:underline">Resume</a>
                            @else
                                <a href="{{ route('quizzes.result', $attempt) }}" class="text-primary-600 font-medium hover:underline">View</a>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No quiz attempts yet.</td></tr>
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
