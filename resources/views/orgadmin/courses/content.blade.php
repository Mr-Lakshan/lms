@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Course Content - ' . $course->title)

@section('content')
<div class="max-w-7xl mx-auto">
    <!-- Breadcrumb -->
    <nav class="flex mb-6" aria-label="Breadcrumb">
        <ol class="inline-flex items-center space-x-1 md:space-x-3">
            <li class="inline-flex items-center">
                <a href="{{ $panelHome ?? route('admin.dashboard') }}" class="inline-flex items-center text-sm font-medium text-gray-700 hover:text-primary-600">
                    <svg class="w-4 h-4 mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M10.707 2.293a1 1 0 00-1.414 0l-7 7a1 1 0 001.414 1.414L4 10.414V17a1 1 0 001 1h2a1 1 0 001-1v-2a1 1 0 011-1h2a1 1 0 011 1v2a1 1 0 001 1h2a1 1 0 001-1v-6.586l.293.293a1 1 0 001.414-1.414l-7-7z"></path>
                    </svg>
                    Dashboard
                </a>
            </li>
            <li>
                <div class="flex items-center">
                    <svg class="w-6 h-6 text-gray-400" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd"></path>
                    </svg>
                    <a href="{{ route('admin.courses.index') }}" class="ml-1 text-sm font-medium text-gray-700 hover:text-primary-600 md:ml-2">Courses</a>
                </div>
            </li>
            <li>
                <div class="flex items-center">
                    <svg class="w-6 h-6 text-gray-400" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd"></path>
                    </svg>
                    <span class="ml-1 text-sm font-medium text-gray-500 md:ml-2">Content</span>
                </div>
            </li>
        </ol>
    </nav>

    <!-- Page Header -->
    <div class="bg-gradient-to-r from-primary-600 to-mahogany-600 rounded-lg shadow-lg p-8 mb-8 text-white">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div>
                <h1 class="text-3xl font-bold mb-2">{{ $course->title }}</h1>
                <p class="text-sm text-white/80 mb-1">Teacher: {{ $course->teacher->name ?? 'Unassigned' }} · {{ ucfirst($course->status) }}</p>
                <p class="text-primary-100">{{ $course->description }}</p>
                <div class="flex items-center space-x-6 mt-4 text-sm">
                    <div class="flex items-center">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                        </svg>
                        <span>{{ $course->chapters->count() }} Chapters</span>
                    </div>
                    <div class="flex items-center">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        <span>{{ $course->total_lessons ?? 0 }} Lessons</span>
                    </div>
                    <div class="flex items-center">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span>{{ $course->duration_hours ?? 0 }} Hours</span>
                    </div>
                </div>
            </div>

            <!-- Actions -->
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('admin.courses.students', $course) }}" class="px-4 py-2 bg-white text-primary-700 rounded-lg hover:bg-primary-50 transition duration-150 font-medium">
                    Students ({{ $course->enrollments()->count() }})
                </a>
                <a href="{{ route('admin.live-classes.index', ['course' => $course->id]) }}" class="px-4 py-2 bg-white text-primary-700 rounded-lg hover:bg-primary-50 transition duration-150 font-medium">
                    Live classes
                </a>
                <a href="{{ route('forum.index', $course) }}" class="px-4 py-2 bg-white text-primary-700 rounded-lg hover:bg-primary-50 transition duration-150 font-medium">
                    Discussion ({{ $course->forumTopics()->where('is_hidden', false)->count() }})
                </a>
                <form method="POST" action="{{ route('admin.courses.duplicate', $course) }}" onsubmit="return confirm('Duplicate this course with all chapters, lessons and quizzes?')">
                    @csrf
                    <button type="submit" class="px-4 py-2 bg-white/10 text-white rounded-lg hover:bg-white/20 transition duration-150 font-medium backdrop-blur-sm">Duplicate</button>
                </form>
                <a href="{{ route('admin.courses.edit', $course) }}" class="px-4 py-2 bg-white text-primary-700 rounded-lg hover:bg-primary-50 transition duration-150 font-medium">
                    <svg class="w-5 h-5 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                    </svg>
                    Edit Details
                </a>
                <a href="{{ route('admin.courses.index') }}" class="px-4 py-2 bg-white/10 text-white rounded-lg hover:bg-white/20 transition duration-150 font-medium backdrop-blur-sm">
                    <svg class="w-5 h-5 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    Back to Courses
                </a>
            </div>
        </div>
    </div>

    <!-- Livewire Component -->
    @livewire('course-content', ['courseId' => $course->id])
</div>
@endsection