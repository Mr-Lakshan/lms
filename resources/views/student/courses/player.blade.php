@extends('layouts.student')

@section('title', ($lesson->title ?? $quiz->title) . ' - ' . $course->title)
@section('main_class', 'py-6')
@section('container_class', 'max-w-[90rem] mx-auto px-4 sm:px-6 lg:px-8')

@section('content')
@php
    // Study assistant context; no AI chat while a quiz is open.
    $aiChatCourse = $course;
    $aiChatLesson = $lesson ?? null;
    $aiChatHidden = ! $aiChatLesson || $aiChatLesson->isQuiz();
@endphp
@php
    $itemUrl = fn ($item) => \App\Http\Controllers\Student\CourseController::itemUrl($course, $item);
    $doneCount = count(array_filter($status));
    $total = count($status);
    $pct = $enrollment && $enrollment->grantsAccess() ? (int) round((float) $enrollment->progress_percentage) : 0;
    $currentDone = $status[$currentKey] ?? false;
    $byChapter = $items->where('type', 'lesson')->groupBy(fn ($i) => $i['chapter']->id);
    $courseQuizzes = $items->where('type', 'quiz');

    // Quiz panel data (quiz lessons and course-level quizzes)
    $quizAttempts = $quiz ? ($attemptsByQuiz[$quiz->id] ?? collect()) : collect();
    $inProgress = $quizAttempts->firstWhere('status', 'in_progress');
    $submitted = $quizAttempts->whereIn('status', ['completed', 'graded']);
    $lastSubmitted = $submitted->first();
    $best = $submitted->where('status', 'graded')->max('percentage');
    $passed = $submitted->where('status', 'graded')->where('passed', true)->isNotEmpty();
    $pendingReview = $submitted->firstWhere('status', 'completed');
    $attemptsLeft = $quiz && $quiz->max_attempts ? max(0, $quiz->max_attempts - $submitted->count()) : null;
    $quizReady = $quiz && $quiz->is_published && $quiz->questions->isNotEmpty();
@endphp

<div class="grid grid-cols-1 lg:grid-cols-[20rem_1fr] gap-6" x-data="{ outline: false }">
    <!-- Outline sidebar -->
    <aside class="lg:sticky lg:top-6 lg:self-start">
        <div class="bg-white rounded-xl shadow-sm overflow-hidden">
            <div class="p-4 border-b border-gray-100">
                <a href="{{ route('student.courses.show', $course) }}" class="text-sm font-semibold text-gray-900 hover:text-primary-600 line-clamp-2">{{ $course->title }}</a>
                @unless($isPreview)
                <div class="mt-3 flex items-center gap-2">
                    <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                        <div class="h-full rounded-full {{ $enrollment->isCompleted() ? 'bg-green-600' : 'bg-primary-600' }}" style="width: {{ $pct }}%"></div>
                    </div>
                    <span class="text-xs font-semibold text-gray-700">{{ $pct }}%</span>
                </div>
                @if($course->forum_enabled)
                <a href="{{ route('forum.index', $course) }}" class="mt-3 inline-flex items-center gap-1.5 text-xs font-medium text-primary-700 hover:underline">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a2 2 0 01-2-2v-1m10-7V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l4-4h4a2 2 0 002-2z"/></svg>
                    Ask in the course discussion
                </a>
                @endif
                <p class="mt-1 text-xs text-gray-500">{{ $doneCount }} of {{ $total }} done</p>
                @endunless
                <button type="button" class="mt-3 lg:hidden text-sm font-medium text-primary-600" @click="outline = !outline"
                    x-text="outline ? 'Hide course content' : 'Show course content'">Show course content</button>
            </div>
            <nav class="max-h-[70vh] overflow-y-auto" :class="outline ? '' : 'hidden lg:block'">
                @foreach($byChapter as $chapterItems)
                <div>
                    <p class="px-4 pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $chapterItems->first()['chapter']->title }}</p>
                    <ul>
                        @foreach($chapterItems as $item)
                        @php
                            $isCurrent = $item['key'] === $currentKey;
                            $done = $status[$item['key']] ?? false;
                            $locked = $isPreview && ! $item['model']->is_free;
                        @endphp
                        <li>
                            <a href="{{ $locked ? route('student.courses.show', $course) : $itemUrl($item) }}"
                                class="flex items-start gap-2 px-4 py-2 text-sm {{ $isCurrent ? 'bg-primary-50 text-primary-800 font-medium border-l-4 border-primary-600' : 'text-gray-700 hover:bg-gray-50 border-l-4 border-transparent' }} {{ $locked ? 'opacity-50' : '' }}">
                                @if($done)
                                    <svg class="w-4 h-4 mt-0.5 text-green-600 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                @elseif($locked)
                                    <svg class="w-4 h-4 mt-0.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                @else
                                    <span class="w-4 h-4 mt-0.5 rounded-full border-2 {{ $isCurrent ? 'border-primary-600' : 'border-gray-300' }} flex-shrink-0"></span>
                                @endif
                                <span class="flex-1">{{ $item['model']->title }}</span>
                            </a>
                        </li>
                        @endforeach
                    </ul>
                </div>
                @endforeach

                @if($courseQuizzes->count())
                <div class="pb-2">
                    <p class="px-4 pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">Final assessment</p>
                    <ul>
                        @foreach($courseQuizzes as $item)
                        @php $isCurrent = $item['key'] === $currentKey; $done = $status[$item['key']] ?? false; @endphp
                        <li>
                            <a href="{{ $isPreview ? route('student.courses.show', $course) : $itemUrl($item) }}"
                                class="flex items-start gap-2 px-4 py-2 text-sm {{ $isCurrent ? 'bg-primary-50 text-primary-800 font-medium border-l-4 border-primary-600' : 'text-gray-700 hover:bg-gray-50 border-l-4 border-transparent' }} {{ $isPreview ? 'opacity-50' : '' }}">
                                @if($done)
                                    <svg class="w-4 h-4 mt-0.5 text-green-600 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                @else
                                    <span class="w-4 h-4 mt-0.5 rounded-full border-2 {{ $isCurrent ? 'border-primary-600' : 'border-gray-300' }} flex-shrink-0"></span>
                                @endif
                                <span class="flex-1">{{ $item['model']->title }}</span>
                            </a>
                        </li>
                        @endforeach
                    </ul>
                </div>
                @endif
            </nav>
        </div>
    </aside>

    <!-- Main -->
    <section class="min-w-0 space-y-4">
        @if($isPreview)
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-green-50 border border-green-200 text-green-900 rounded-lg px-4 py-3 text-sm">
            <span><span class="font-semibold">Free preview.</span> Enroll to unlock every lesson and track your progress.</span>
            <a href="{{ route('student.courses.show', $course) }}" class="font-semibold hover:underline">View course &rarr;</a>
        </div>
        @endif

        <div class="bg-white rounded-xl shadow-sm overflow-hidden">
            <div class="px-6 py-5 border-b border-gray-100">
                <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">
                    {{ $lesson ? $lesson->chapter->title : 'Final assessment' }}
                    @if($position) · {{ $position }} of {{ $total }} @endif
                </p>
                <div class="mt-1 flex flex-wrap items-center gap-3">
                    <h1 class="text-2xl font-bold text-gray-900">{{ $lesson->title ?? $quiz->title }}</h1>
                    @if($currentDone)
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">Completed</span>
                    @endif
                </div>
                @if($lesson)
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-gray-500">
                    <span class="px-2 py-0.5 bg-gray-100 rounded-full">{{ $lesson->type_label }}</span>
                    @if($lesson->duration_minutes)<span class="px-2 py-0.5 bg-gray-100 rounded-full">{{ $lesson->formatted_duration }}</span>@endif
                </div>
                @endif
            </div>

            <div class="p-6 space-y-6">
                @if($lesson && ! $lesson->isQuiz())
                    @include('partials.lesson-content', ['lesson' => $lesson, 'studentView' => true])
                @endif

                {{-- Assignment submission --}}
                @if($lesson && $lesson->isAssignment() && $lesson->assignment?->is_published)
                    @include('student.assignments.panel', ['assignment' => $lesson->assignment, 'submission' => $submission ?? null])
                @endif

                {{-- Quiz panel: quiz lessons and course-level quizzes --}}
                @if(! $lesson || $lesson->isQuiz())
                    @if($quizReady)
                    <div class="rounded-xl border border-purple-100 bg-purple-50 p-6">
                        @if($quiz->description)<p class="text-gray-700">{{ $quiz->description }}</p>@endif
                        @if($quiz->instructions)<p class="mt-2 text-sm text-gray-600 whitespace-pre-line">{{ $quiz->instructions }}</p>@endif

                        <dl class="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
                            <div><dt class="text-gray-500">Questions</dt><dd class="font-semibold text-gray-900">{{ $quiz->questions_per_attempt }}</dd></div>
                            <div><dt class="text-gray-500">Time limit</dt><dd class="font-semibold text-gray-900">{{ $quiz->formatted_time_limit }}</dd></div>
                            <div><dt class="text-gray-500">Pass mark</dt><dd class="font-semibold text-gray-900">{{ $quiz->passing_score }}%</dd></div>
                            <div><dt class="text-gray-500">Attempts</dt><dd class="font-semibold text-gray-900">{{ $quiz->max_attempts ? $submitted->count() . ' / ' . $quiz->max_attempts : $submitted->count() . ' (unlimited)' }}</dd></div>
                        </dl>

                        @if($submitted->isNotEmpty())
                        <div class="mt-5 p-4 rounded-lg bg-white border border-purple-100 text-sm">
                            @if($passed)
                                <p class="font-semibold text-green-700">Passed · best score {{ rtrim(rtrim(number_format((float) $best, 1), '0'), '.') }}%</p>
                            @elseif($pendingReview)
                                <p class="font-semibold text-amber-700">Your last attempt is waiting for your teacher to grade it.</p>
                            @else
                                <p class="font-semibold text-red-700">Not passed yet · best score {{ rtrim(rtrim(number_format((float) $best, 1), '0'), '.') }}%</p>
                            @endif
                        </div>
                        @endif

                        <div class="mt-5 flex flex-wrap gap-3">
                            @if($isPreview && $quiz->lesson_id === null)
                                <span class="text-sm text-gray-600">Enroll to take this quiz.</span>
                            @elseif($inProgress)
                                <a href="{{ route('quizzes.take', ['quizId' => $quiz->id]) }}" class="px-5 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Resume quiz</a>
                            @elseif($attemptsLeft === 0)
                                <span class="px-5 py-2.5 bg-gray-100 text-gray-500 rounded-lg font-medium">No attempts left</span>
                            @else
                                <a href="{{ route('quizzes.take', ['quizId' => $quiz->id]) }}" class="px-5 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">
                                    {{ $submitted->isEmpty() ? 'Start quiz' : 'Retake quiz' }}
                                </a>
                            @endif
                            @if($lastSubmitted)
                                <a href="{{ route('quizzes.result', $lastSubmitted) }}" class="px-5 py-2.5 bg-white border border-gray-300 text-gray-700 rounded-lg font-medium hover:bg-gray-50">View last result</a>
                            @endif
                        </div>
                        <p class="mt-3 text-xs text-gray-500">Passing this quiz completes {{ $lesson ? 'this lesson' : 'the final assessment' }}.</p>
                    </div>
                    @else
                    <div class="p-8 text-center text-gray-500 bg-gray-50 rounded-lg">The quiz for this lesson isn't ready yet. You can mark the lesson complete and come back later.</div>
                    @endif
                @endif
            </div>

            <!-- Bottom navigation -->
            <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                <div class="sm:w-1/3">
                    @if($previous)
                    <a href="{{ $itemUrl($previous) }}" class="inline-flex items-center text-sm text-gray-700 hover:text-primary-600 max-w-full">
                        <span class="mr-1">&larr;</span><span class="truncate">{{ $previous['model']->title }}</span>
                    </a>
                    @endif
                </div>

                <div class="sm:w-1/3 flex justify-center">
                    @if($lesson && ! $isPreview)
                        @if($currentDone && ! $completesByQuiz && ! ($completesByAssignment ?? false))
                            <form method="POST" action="{{ route('student.courses.lesson.incomplete', [$course, $lesson]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs text-gray-500 hover:text-gray-700 underline">Mark as not complete</button>
                            </form>
                        @elseif(! $currentDone && ! ($completesByQuiz && $quizReady) && ! ($completesByAssignment ?? false))
                            <form method="POST" action="{{ route('student.courses.lesson.complete', [$course, $lesson]) }}">
                                @csrf
                                <button type="submit" class="px-6 py-2.5 bg-green-600 text-white rounded-lg font-semibold hover:bg-green-700">
                                    Mark complete{{ $next ? ' & continue' : '' }}
                                </button>
                            </form>
                        @endif
                    @endif
                </div>

                <div class="sm:w-1/3 flex sm:justify-end">
                    @if($next)
                    @php $nextLocked = $isPreview && ($next['type'] === 'quiz' || ! $next['model']->is_free); @endphp
                    <a href="{{ $nextLocked ? route('student.courses.show', $course) : $itemUrl($next) }}" class="inline-flex items-center text-sm text-gray-700 hover:text-primary-600 max-w-full">
                        <span class="truncate">{{ $next['model']->title }}</span><span class="ml-1">&rarr;</span>
                    </a>
                    @elseif(! $isPreview)
                    <a href="{{ route('student.courses.show', $course) }}" class="text-sm font-medium text-primary-600 hover:underline">Back to course overview</a>
                    @endif
                </div>
            </div>
        </div>
    </section>
</div>

@if($lesson && ! $isPreview)
@push('scripts')
<script>
    // Count time on this lesson while the tab is visible (sent every 30 seconds).
    (function () {
        const url = @js(route('student.courses.lesson.heartbeat', [$course, $lesson]));
        const token = document.querySelector('meta[name="csrf-token"]').content;
        let seconds = 0;
        setInterval(function () {
            if (document.visibilityState !== 'visible') return;
            seconds += 5;
            if (seconds >= 30) {
                const body = new URLSearchParams({ seconds: String(seconds), _token: token });
                seconds = 0;
                fetch(url, { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' }, keepalive: true }).catch(() => {});
            }
        }, 5000);
    })();
</script>
@endpush
@endif
@endsection
