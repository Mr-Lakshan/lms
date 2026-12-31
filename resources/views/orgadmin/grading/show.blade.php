@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Grade Attempt')

@section('content')
@php
    $readable = function ($question, $value) {
        if ($value === null || $value === '' || (is_array($value) && count($value) === 0)) {
            return '—';
        }
        if ($question->isTrueFalse()) {
            return ucfirst((string) (is_array($value) ? ($value[0] ?? '') : $value));
        }
        if ($question->needsManualGrading()) {
            return (string) $value;
        }
        $labels = [];
        foreach ((array) $value as $i) {
            $labels[] = ($question->options ?? [])[(int) $i] ?? $i;
        }
        return implode(', ', $labels);
    };
    $manualCount = $responses->filter(fn ($r) => $r->question->needsManualGrading())->count();
@endphp
<div class="max-w-5xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500">
        <a href="{{ route('admin.grading.index') }}" class="hover:text-primary-600">Grading</a>
        <span class="mx-2">/</span>
        <a href="{{ route('admin.grading.index', ['status' => 'all', 'quiz' => $attempt->quiz_id]) }}" class="hover:text-primary-600">{{ $attempt->quiz->title }}</a>
        <span class="mx-2">/</span>
        <span class="text-gray-700 font-medium">{{ $attempt->user->name ?? 'Student' }}</span>
    </nav>

    <!-- Summary -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ $attempt->user->name ?? 'Deleted user' }}</h1>
                <p class="text-sm text-gray-500">{{ $attempt->user->email ?? '' }}</p>
                <p class="mt-2 text-sm text-gray-600">
                    {{ $attempt->quiz->title }} · {{ $attempt->quiz->resolveCourse()?->title }} · Attempt #{{ $attempt->attempt_number }}
                    · submitted {{ \App\Support\Regional::format($attempt->completed_at, 'M j, Y g:i A') }} · {{ $attempt->time_elapsed }}
                </p>
            </div>
            <div class="text-left md:text-right">
                <p class="text-3xl font-bold text-gray-900">{{ $attempt->score }}/{{ $attempt->max_score }}</p>
                <p class="text-sm text-gray-500">{{ rtrim(rtrim(number_format((float) $attempt->percentage, 2), '0'), '.') }}% · pass mark {{ $attempt->quiz->passing_score }}%</p>
                <p class="mt-1">
                    @if($attempt->isPendingReview())
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">{{ $attempt->pendingResponsesCount() }} answer(s) awaiting review</span>
                    @elseif($attempt->passed)
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">Passed</span>
                    @else
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800">Not passed</span>
                    @endif
                </p>
                @if($attempt->grader)
                    <p class="mt-1 text-xs text-gray-400">Graded by {{ $attempt->grader->name }} {{ $attempt->graded_at?->diffForHumans() }}</p>
                @endif
            </div>
        </div>

        @if($previousAttempts->isNotEmpty())
        <div class="mt-4 pt-4 border-t border-gray-100 text-sm text-gray-600 flex flex-wrap items-center gap-2">
            <span>Other attempts:</span>
            @foreach($previousAttempts as $prev)
                <a href="{{ route('admin.grading.show', $prev->id) }}" class="px-2 py-1 rounded bg-gray-100 hover:bg-gray-200">
                    #{{ $prev->attempt_number }} · {{ rtrim(rtrim(number_format((float) $prev->percentage, 1), '0'), '.') }}%{{ $prev->status === 'completed' ? ' (pending)' : '' }}
                </a>
            @endforeach
        </div>
        @endif
    </div>

    @php
        $aiPendingCount = $responses->filter(fn ($r) => $r->question->needsManualGrading() && empty($r->ai_review) && trim((string) $r->answer) !== '')->count();
    @endphp
    @if($aiGrading && $aiPendingCount > 1)
    <form method="POST" action="{{ route('admin.grading.ai.attempt', $attempt) }}" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-violet-200 bg-violet-50 px-4 py-3 text-sm text-violet-900">
        @csrf
        <span>{{ $aiPendingCount }} written answers have no AI suggestion yet.</span>
        <button type="submit" class="px-3 py-1.5 bg-violet-600 text-white rounded-md text-xs font-semibold hover:bg-violet-700" onclick="this.disabled=true; this.textContent='Asking AI… (this can take a minute)'; this.form.submit();">Suggest grades for all of them</button>
    </form>
    @endif

    {{-- One small form per answer for "Suggest a grade with AI" (buttons inside the grading form point here). --}}
    @foreach($responses as $response)
        @if($response->question->needsManualGrading())
        <form id="ai-response-{{ $response->id }}" method="POST" action="{{ route('admin.grading.ai.response', $response) }}" class="hidden">@csrf</form>
        @endif
    @endforeach

    <form method="POST" action="{{ route('admin.grading.update', $attempt) }}" class="space-y-4">
        @csrf
        @method('PUT')

        @if($manualCount === 0)
        <div class="bg-blue-50 border border-blue-100 text-blue-800 text-sm rounded-lg px-4 py-3">
            Every question in this attempt was graded automatically. You can still override points or leave feedback.
        </div>
        @endif

        @foreach($responses as $i => $response)
            @php
                $q = $response->question;
                $manual = $q->needsManualGrading();
                $pending = $response->isPendingReview();
                $field = "grades.{$response->id}";
            @endphp
            <div id="response-{{ $response->id }}" class="scroll-mt-6 bg-white rounded-lg shadow-sm border {{ $pending ? 'border-amber-300 ring-1 ring-amber-200' : 'border-gray-200' }} p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-medium text-gray-500 uppercase">Question {{ $i + 1 }} · {{ $q->type_label }} · {{ $q->points }} {{ Str::plural('point', $q->points) }}</p>
                        <p class="mt-1 font-medium text-gray-900 whitespace-pre-line">{{ $q->question_text }}</p>
                    </div>
                    @if($pending)
                        <span class="shrink-0 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Needs grading</span>
                    @elseif($response->is_correct)
                        <span class="shrink-0 px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">{{ $manual ? 'Full marks' : 'Correct' }}</span>
                    @elseif($response->points_earned > 0)
                        <span class="shrink-0 px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800">Partial</span>
                    @else
                        <span class="shrink-0 px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800">Incorrect</span>
                    @endif
                </div>

                @if($q->image_url)
                    <img loading="lazy" decoding="async" src="{{ $q->image_url }}" alt="" class="mt-3 max-h-48 rounded border border-gray-200">
                @endif

                <div class="mt-4 grid grid-cols-1 {{ $manual && $q->sample_answer ? 'md:grid-cols-2' : '' }} gap-4">
                    <div>
                        <p class="text-xs font-semibold text-gray-500 uppercase mb-1">Student's answer</p>
                        <div class="text-sm text-gray-900 bg-gray-50 border border-gray-200 rounded-lg p-3 whitespace-pre-line {{ $manual ? 'min-h-[5rem]' : '' }}">{{ $readable($q, $response->given_answer) }}</div>
                        @if($q->isEssay() && $response->answer)
                            <p class="mt-1 text-xs text-gray-400">{{ str_word_count(strip_tags($response->answer)) }} words</p>
                        @endif
                        @unless($manual)
                            <p class="mt-2 text-xs text-gray-500">Correct answer: <span class="text-green-700 font-medium">{{ $readable($q, $q->correct_answers) }}</span></p>
                        @endunless
                    </div>
                    @if($manual && $q->sample_answer)
                    <div>
                        <p class="text-xs font-semibold text-gray-500 uppercase mb-1">{{ $q->isEssay() ? 'Grading guide' : 'Sample answer' }}</p>
                        <div class="text-sm text-gray-700 bg-cream-100 border border-cream-500 rounded-lg p-3 whitespace-pre-line">{{ $q->sample_answer }}</div>
                    </div>
                    @endif
                </div>

                @if($manual && trim((string) $response->answer) !== '')
                    @include('orgadmin.grading._ai-review', [
                        'similarity' => $similarity[$response->id] ?? null,
                        'review' => $response->ai_review,
                        'formId' => 'ai-response-' . $response->id,
                        'pointsField' => 'input[name="grades[' . $response->id . '][points]"]',
                        'feedbackField' => 'textarea[name="grades[' . $response->id . '][feedback]"]',
                        'unit' => 'points',
                    ])
                @endif

                <div class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-4 items-start">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Points (max {{ $q->points }})</label>
                        <div class="flex items-center gap-2">
                            <input type="number" name="grades[{{ $response->id }}][points]" min="0" max="{{ $q->points }}"
                                value="{{ old("$field.points", $pending ? '' : $response->points_earned) }}"
                                @if($pending) placeholder="0 – {{ $q->points }}" @endif
                                class="w-24 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 @error("$field.points") border-red-500 @enderror">
                            @if($manual)
                            <button type="button" class="text-xs text-primary-600 hover:underline" onclick="this.previousElementSibling.value='{{ $q->points }}'">Full</button>
                            <button type="button" class="text-xs text-gray-500 hover:underline" onclick="this.parentElement.querySelector('input').value='0'">Zero</button>
                            @endif
                        </div>
                        @error("$field.points") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="md:col-span-3">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Feedback for the student (optional)</label>
                        <textarea name="grades[{{ $response->id }}][feedback]" rows="{{ $manual ? 3 : 1 }}"
                            class="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">{{ old("$field.feedback", $response->feedback) }}</textarea>
                        @if($response->grader)
                            <p class="mt-1 text-xs text-gray-400">Last graded by {{ $response->grader->name }} {{ $response->graded_at?->diffForHumans() }}</p>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach

        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
            <label class="block text-sm font-medium text-gray-700 mb-1">Overall feedback on this attempt (optional)</label>
            <textarea name="attempt_feedback" rows="3" class="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">{{ old('attempt_feedback', $attempt->feedback) }}</textarea>
        </div>

        <div class="flex flex-col sm:flex-row justify-end gap-3 sticky bottom-0 bg-cream-100/90 backdrop-blur py-4">
            <a href="{{ route('quizzes.result', $attempt) }}" target="_blank" class="px-5 py-2.5 border border-gray-300 bg-white rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50 text-center">View as student</a>
            <button type="submit" class="px-5 py-2.5 bg-white border border-primary-600 text-primary-700 rounded-lg text-sm font-semibold hover:bg-primary-50">Save grades</button>
            <button type="submit" name="next" value="1" class="px-5 py-2.5 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-primary-700">Save &amp; grade next</button>
        </div>
    </form>
</div>
@endsection
