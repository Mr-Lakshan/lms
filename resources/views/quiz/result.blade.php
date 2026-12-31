<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quiz Result - {{ $quiz->title }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.brand-styles')
</head>
<body class="font-sans antialiased bg-cream-100 min-h-screen">
    @php
        $viewer = auth()->user();
        $isOwner = $attempt->user_id === $viewer->id;
        $isStaff = ! $isOwner || $viewer->isOrgAdmin() || $viewer->isTeacher() || $viewer->isSuperAdmin();
        $pendingReview = $attempt->isPendingReview();
        $passed = (bool) $attempt->passed;
        $pct = $attempt->percentage !== null ? (float) $attempt->percentage : 0;
        // Staff always see answers; students only when the quiz allows it.
        $showAnswers = $quiz->show_correct_answers || ! $isOwner;
        $canRetake = $isOwner && $quiz->is_published && $quiz->canUserAttempt($attempt->user_id);

        // Show responses in the order the student saw them.
        $order = array_flip((array) ($attempt->question_ids ?? []));
        $responses = $attempt->responses->sortBy(fn ($r) => $order[$r->question_id] ?? PHP_INT_MAX)->values();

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
            $opts = $question->options ?? [];
            $labels = [];
            foreach ((array) $value as $i) {
                $labels[] = $opts[(int) $i] ?? $i;
            }
            return implode(', ', $labels);
        };

        $quizCourseId = $quiz->course_id;
        $studentBackUrl = $quizCourseId
            ? ($quiz->lesson_id
                ? route('student.courses.lesson', [$quizCourseId, $quiz->lesson_id])
                : route('student.courses.quiz', [$quizCourseId, $quiz->id]))
            : route('student.dashboard');
        $backUrl = $isOwner
            ? ($viewer->isStudent() ? $studentBackUrl : route('quizzes.history'))
            : route('admin.grading.index');
    @endphp

    <!-- Top bar -->
    <header class="bg-white border-b border-gray-200">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <span class="text-lg font-bold text-primary-600">{{ $viewer->organization->name ?? config('app.name', 'LMS') }}</span>
            <a href="{{ $backUrl }}" class="text-sm text-gray-500 hover:text-primary-600">&larr; {{ $isOwner && $viewer->isStudent() && $quizCourseId ? 'Back to course' : 'Back' }}</a>
        </div>
    </header>

    <main class="py-10">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            @if(! $isOwner)
            <div class="mb-4 text-sm text-gray-600 bg-white border border-gray-200 rounded-lg px-4 py-3 flex items-center justify-between gap-4">
                <span>Attempt by <span class="font-semibold text-gray-900">{{ $attempt->user->name ?? 'Unknown' }}</span> ({{ $attempt->user->email ?? '' }})</span>
                @if($isStaff && ($viewer->isOrgAdmin() || $viewer->isTeacher()))
                <a href="{{ route('admin.grading.show', $attempt) }}" class="font-semibold text-primary-600 hover:underline">{{ $pendingReview ? 'Grade this attempt' : 'Edit grades' }}</a>
                @endif
            </div>
            @endif

            <!-- Score summary -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden mb-6">
                <div class="p-8 text-center {{ $pendingReview ? 'bg-amber-50' : ($passed ? 'bg-green-50' : 'bg-red-50') }}">
                    <div class="mx-auto w-20 h-20 rounded-full flex items-center justify-center {{ $pendingReview ? 'bg-amber-100' : ($passed ? 'bg-green-100' : 'bg-red-100') }}">
                        @if($pendingReview)
                        <svg class="w-11 h-11 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        @elseif($passed)
                        <svg class="w-11 h-11 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        @else
                        <svg class="w-11 h-11 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        @endif
                    </div>
                    <h1 class="mt-4 text-2xl font-bold {{ $pendingReview ? 'text-amber-800' : ($passed ? 'text-green-800' : 'text-red-800') }}">
                        {{ $pendingReview ? 'Awaiting review' : ($passed ? 'Passed' : 'Not Passed') }}
                    </h1>
                    <p class="mt-1 text-sm text-gray-600">{{ $quiz->title }}</p>
                    @if($pendingReview)
                    <p class="mt-2 text-sm text-amber-800">
                        {{ $attempt->pendingResponsesCount() }} {{ Str::plural('answer', $attempt->pendingResponsesCount()) }} will be graded by your teacher. The score below is provisional.
                    </p>
                    @endif
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 divide-x divide-gray-200 border-t border-gray-200">
                    <div class="p-5 text-center">
                        <div class="text-2xl font-bold text-gray-900">{{ rtrim(rtrim(number_format($pct, 2), '0'), '.') }}%</div>
                        <div class="text-xs text-gray-500 mt-1">{{ $pendingReview ? 'Score so far' : 'Score' }}</div>
                    </div>
                    <div class="p-5 text-center">
                        <div class="text-2xl font-bold text-gray-900">{{ $attempt->score }}/{{ $attempt->max_score }}</div>
                        <div class="text-xs text-gray-500 mt-1">Points</div>
                    </div>
                    <div class="p-5 text-center">
                        <div class="text-2xl font-bold text-gray-900">{{ $pendingReview ? '…' : $attempt->grade }}</div>
                        <div class="text-xs text-gray-500 mt-1">Grade</div>
                    </div>
                    <div class="p-5 text-center">
                        <div class="text-2xl font-bold text-gray-900">{{ $attempt->time_elapsed }}</div>
                        <div class="text-xs text-gray-500 mt-1">Time taken</div>
                    </div>
                </div>
                <div class="px-6 py-4 bg-gray-50 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-sm">
                    <span class="text-gray-500">
                        Attempt #{{ $attempt->attempt_number }} &middot; Pass mark {{ $quiz->passing_score }}%
                        @if($quiz->max_attempts)
                            &middot; {{ $quiz->submittedAttemptsCount($attempt->user_id) }} of {{ $quiz->max_attempts }} attempt(s) used
                        @endif
                    </span>
                    <div class="flex items-center gap-3">
                        @if($isOwner)
                        <a href="{{ route('quizzes.history', ['quiz' => $quiz->id]) }}" class="text-gray-600 hover:text-primary-600">Attempt history</a>
                        @endif
                        @if($canRetake)
                        <a href="{{ route('quizzes.take', ['quizId' => $quiz->id]) }}"
                            class="inline-flex items-center px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-mahogany-950 transition duration-150">
                            Retake Quiz
                        </a>
                        @endif
                    </div>
                </div>
            </div>

            @if($attempt->feedback)
            <div class="mb-6 bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <h2 class="text-sm font-semibold text-gray-700">Feedback from {{ $attempt->grader->name ?? 'your teacher' }}</h2>
                <p class="mt-2 text-gray-800 whitespace-pre-line">{{ $attempt->feedback }}</p>
            </div>
            @endif

            <!-- Per-question review -->
            @if($showAnswers)
            <div class="space-y-4">
                <h2 class="text-lg font-semibold text-gray-900">Review</h2>
                @foreach($responses as $i => $response)
                    @php
                        $q = $response->question;
                        $manual = $q->needsManualGrading();
                        $pending = $response->isPendingReview();
                        $correct = $response->is_correct === true;
                        $partial = $manual && ! $pending && ! $correct && $response->points_earned > 0;
                    @endphp
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                        <div class="flex items-start justify-between gap-4">
                            <p class="font-medium text-gray-900 whitespace-pre-line">
                                <span class="text-gray-400 mr-1">{{ $i + 1 }}.</span>{{ $q->question_text }}
                            </p>
                            @if($pending)
                                <span class="shrink-0 inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-200">Pending review</span>
                            @elseif($correct)
                                <span class="shrink-0 inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800 border border-green-200">{{ $manual ? 'Full marks' : 'Correct' }}</span>
                            @elseif($partial)
                                <span class="shrink-0 inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800 border border-blue-200">Partial credit</span>
                            @else
                                <span class="shrink-0 inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800 border border-red-200">Incorrect</span>
                            @endif
                        </div>
                        @if($q->image_url)
                            <img loading="lazy" decoding="async" src="{{ $q->image_url }}" alt="" class="mt-3 max-h-56 rounded-lg border border-gray-200">
                        @endif
                        <dl class="mt-4 space-y-2 text-sm">
                            <div class="flex flex-col sm:flex-row gap-1 sm:gap-2">
                                <dt class="text-gray-500 sm:w-32 shrink-0">Your answer</dt>
                                <dd class="text-gray-900 font-medium whitespace-pre-line">{{ $readable($q, $response->given_answer) }}</dd>
                            </div>
                            @if(! $manual && ! $correct)
                            <div class="flex flex-col sm:flex-row gap-1 sm:gap-2">
                                <dt class="text-gray-500 sm:w-32 shrink-0">Correct answer</dt>
                                <dd class="text-green-700 font-medium">{{ $readable($q, $q->correct_answers) }}</dd>
                            </div>
                            @endif
                            @if($manual && $q->sample_answer && (! $pending || ! $isOwner))
                            <div class="flex flex-col sm:flex-row gap-1 sm:gap-2">
                                <dt class="text-gray-500 sm:w-32 shrink-0">{{ $q->isEssay() ? 'Model answer' : 'Sample answer' }}</dt>
                                <dd class="text-gray-700 whitespace-pre-line">{{ $q->sample_answer }}</dd>
                            </div>
                            @endif
                            <div class="flex flex-col sm:flex-row gap-1 sm:gap-2">
                                <dt class="text-gray-500 sm:w-32 shrink-0">Points</dt>
                                <dd class="text-gray-900">{{ $pending ? '—' : $response->points_earned }} / {{ $q->points }}</dd>
                            </div>
                        </dl>
                        @if($response->feedback)
                        <div class="mt-4 text-sm text-gray-700 bg-blue-50 border border-blue-100 rounded-lg p-4">
                            <span class="font-semibold">Teacher feedback:</span> <span class="whitespace-pre-line">{{ $response->feedback }}</span>
                        </div>
                        @endif
                        @if($q->explanation)
                        <div class="mt-4 text-sm text-gray-600 bg-cream-100 border border-cream-500 rounded-lg p-4">
                            <span class="font-semibold text-gray-700">Explanation:</span> {{ $q->explanation }}
                        </div>
                        @endif
                    </div>
                @endforeach
            </div>
            @else
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 text-center text-sm text-gray-500">
                Detailed answers are hidden for this quiz.
            </div>
            @endif
        </div>
    </main>
</body>
</html>
