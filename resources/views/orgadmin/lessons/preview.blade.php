@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Preview - ' . $lesson->title)

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <!-- Preview banner -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-amber-50 border border-amber-200 text-amber-900 rounded-lg px-4 py-3 text-sm">
        <span><span class="font-semibold">Preview mode</span> — this is how students will see the lesson.</span>
        <a href="{{ route('admin.courses.content', $course) }}" class="font-medium hover:underline">&larr; Back to course content</a>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-5 border-b border-gray-200">
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">
                {{ $course->title }} · {{ $lesson->chapter->title }}
                @if($position) · Lesson {{ $position }} of {{ $total }} @endif
            </p>
            <h1 class="mt-1 text-2xl font-bold text-gray-900">{{ $lesson->title }}</h1>
            <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                <span class="px-2 py-0.5 bg-gray-100 text-gray-700 rounded-full">{{ $lesson->type_label }}</span>
                @if($lesson->duration_minutes)
                    <span class="px-2 py-0.5 bg-gray-100 text-gray-700 rounded-full">{{ $lesson->formatted_duration }}</span>
                @endif
                @if($lesson->is_free)
                    <span class="px-2 py-0.5 bg-green-100 text-green-700 rounded-full">Free preview</span>
                @endif
            </div>
        </div>

        <div class="p-6 space-y-6">
            @include('partials.lesson-content', ['lesson' => $lesson])

            {{-- QUIZ --}}
            @if($lesson->isQuiz())
                @if($lesson->quiz)
                <div class="p-6 bg-purple-50 border border-purple-100 rounded-lg">
                    <h2 class="text-lg font-semibold text-gray-900">{{ $lesson->quiz->title }}</h2>
                    @if($lesson->quiz->description)<p class="mt-1 text-sm text-gray-600">{{ $lesson->quiz->description }}</p>@endif
                    <p class="mt-3 text-sm text-gray-600">
                        {{ $lesson->quiz->questions_per_attempt }} questions · {{ $lesson->quiz->formatted_time_limit }} · {{ $lesson->quiz->passing_score }}% to pass
                        · {{ $lesson->quiz->max_attempts ? $lesson->quiz->max_attempts . ' attempt(s)' : 'unlimited attempts' }}
                    </p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <a href="{{ route('admin.lessons.quiz', $lesson) }}" class="px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">Edit quiz</a>
                        @if($lesson->quiz->is_published)
                        <a href="{{ route('quizzes.take', ['quizId' => $lesson->quiz->id]) }}" target="_blank" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Try the quiz</a>
                        @else
                        <span class="px-4 py-2 text-sm text-gray-500">Publish the quiz to try it.</span>
                        @endif
                    </div>
                </div>
                @else
                <div class="p-8 text-center text-gray-500 bg-gray-50 rounded-lg">
                    No quiz built yet. <a href="{{ route('admin.lessons.quiz', $lesson) }}" class="text-primary-600 hover:underline">Build it now</a>.
                </div>
                @endif
            @endif


        </div>

        <!-- Navigation -->
        <div class="px-6 py-4 bg-gray-50 border-t border-gray-200 flex items-center justify-between gap-4 text-sm">
            @if($previous)
                <a href="{{ route('admin.lessons.preview', $previous) }}" class="text-gray-700 hover:text-primary-600 truncate">&larr; {{ $previous->title }}</a>
            @else <span></span> @endif
            @if($next)
                <a href="{{ route('admin.lessons.preview', $next) }}" class="text-gray-700 hover:text-primary-600 truncate text-right">{{ $next->title }} &rarr;</a>
            @endif
        </div>
    </div>
</div>
@endsection
