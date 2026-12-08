@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Quiz Builder - ' . $quiz->title)

@section('content')
@php $course = $quiz->resolveCourse(); @endphp
<div class="max-w-7xl mx-auto">
    <nav class="text-sm text-gray-500 mb-6">
        <a href="{{ route('admin.courses.index') }}" class="hover:text-primary-600">Courses</a>
        <span class="mx-2">/</span>
        <a href="{{ route('admin.courses.content', $course) }}" class="hover:text-primary-600">{{ $course->title }}</a>
        <span class="mx-2">/</span>
        <span class="text-gray-700 font-medium">{{ $quiz->title }}</span>
    </nav>

    <div class="bg-gradient-to-r from-primary-600 to-mahogany-700 rounded-lg shadow-lg p-8 mb-8 text-white">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <p class="text-sm text-white/80">Course quiz</p>
                <h1 class="text-3xl font-bold mb-1">{{ $quiz->title }}</h1>
                <p class="text-white/80">{{ $course->title }}</p>
            </div>
            <div class="flex items-center gap-2">
                @if($quiz->is_published)
                <a href="{{ route('quizzes.take', ['quizId' => $quiz->id]) }}" target="_blank"
                    class="px-4 py-2 bg-white text-primary-700 rounded-lg hover:bg-cream-100 transition duration-150 font-semibold">Preview / Take</a>
                @endif
                <a href="{{ route('admin.courses.content', $course) }}" class="px-4 py-2 bg-white/10 text-white rounded-lg hover:bg-white/20 transition duration-150 font-medium">Back to Content</a>
            </div>
        </div>
    </div>

    @livewire('quiz-builder', ['quizId' => $quiz->id])
</div>
@endsection
