@extends('layouts.student')

@section('title', 'Courses')

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-3xl font-bold text-gray-900">Course Catalog</h2>
        <p class="mt-2 text-sm text-gray-600">All courses available in {{ auth()->user()->organization->name ?? 'your organization' }}.</p>
    </div>

    @include('student.partials.recommendations', ['recommendations' => $recommendations ?? collect()])

    <form method="GET" action="{{ route('student.courses.index') }}" class="bg-white rounded-lg shadow-sm p-4 flex flex-col sm:flex-row gap-3">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search courses…" class="flex-1 px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500">
        <select name="level" class="pl-3 pr-10 py-2.5 border border-gray-300 rounded-lg text-sm">
            <option value="">All levels</option>
            @foreach(['beginner', 'intermediate', 'advanced'] as $level)
                <option value="{{ $level }}" @selected(request('level') === $level)>{{ ucfirst($level) }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-5 py-2.5 bg-gray-800 text-white rounded-lg text-sm font-medium">Search</button>
    </form>

    @if($courses->isEmpty())
        <div class="bg-white rounded-lg shadow-sm p-12 text-center text-gray-500">
            {{ request('q') || request('level') ? 'No courses match your search.' : 'No courses have been published yet.' }}
        </div>
    @else
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @foreach($courses as $course)
        @php $enrollment = $enrollments[$course->id] ?? null; $enrolled = $enrollment && $enrollment->grantsAccess(); @endphp
        <a href="{{ route('student.courses.show', $course) }}" class="group bg-white rounded-lg shadow-sm overflow-hidden flex flex-col hover:shadow-md transition">
            <div class="h-40 bg-primary-100 relative">
                @if($course->thumbnail_url)
                    <img loading="lazy" decoding="async" src="{{ $course->thumbnail_url }}" alt="" class="w-full h-full object-cover">
                @else
                    <div class="w-full h-full flex items-center justify-center">
                        <svg class="w-14 h-14 text-primary-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                    </div>
                @endif
                @if($enrolled)
                    <span class="absolute top-3 right-3 px-2.5 py-1 rounded-full text-xs font-semibold {{ $enrollment->isCompleted() ? 'bg-green-600 text-white' : 'bg-white text-primary-700' }}">
                        {{ $enrollment->isCompleted() ? 'Completed' : 'Enrolled · ' . (int) round((float) $enrollment->progress_percentage) . '%' }}
                    </span>
                @endif
            </div>
            <div class="p-5 flex-1 flex flex-col">
                <h3 class="font-semibold text-gray-900 group-hover:text-primary-600">{{ $course->title }}</h3>
                <p class="mt-2 text-sm text-gray-600 line-clamp-2">{{ Str::limit(strip_tags((string) $course->description), 140) }}</p>
                <div class="mt-auto pt-4 flex items-center justify-between text-xs text-gray-500">
                    <span>{{ ucfirst($course->level) }} · {{ $course->lessons_count }} {{ Str::plural('lesson', $course->lessons_count) }}</span>
                    <span class="font-semibold {{ $course->isFree() ? 'text-green-700' : 'text-gray-900' }}">{{ $course->isFree() ? 'Free' : config('lms.currency_symbol', '$') . number_format((float) $course->price, 2) }}</span>
                </div>
                @if($course->teacher)
                <p class="mt-2 text-xs text-gray-500">by {{ $course->teacher->name }}</p>
                @endif
            </div>
        </a>
        @endforeach
    </div>
    <div>{{ $courses->links() }}</div>
    @endif
</div>
@endsection
