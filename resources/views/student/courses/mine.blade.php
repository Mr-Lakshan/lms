@extends('layouts.student')

@section('title', 'My Learning')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">My Learning</h2>
            <p class="mt-2 text-sm text-gray-600">Courses you are enrolled in.</p>
        </div>
        <div class="flex flex-wrap gap-2 text-sm">
            @foreach(['active' => 'In progress', 'completed' => 'Completed', 'dropped' => 'Left', 'all' => 'All'] as $key => $label)
                @php $count = $key === 'all' ? $counts->sum() : ($counts[$key] ?? 0); @endphp
                <a href="{{ route('student.courses.mine', ['status' => $key]) }}"
                    class="px-3 py-1.5 rounded-full {{ $filter === $key ? 'bg-primary-600 text-white' : 'bg-white border border-gray-200 text-gray-700' }}">{{ $label }} ({{ $count }})</a>
            @endforeach
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm divide-y divide-gray-100">
        @forelse($enrollments as $enrollment)
        @php $course = $enrollment->course; $pct = (int) round((float) $enrollment->progress_percentage); @endphp
        <div class="p-5 flex flex-col md:flex-row md:items-center gap-4">
            <a href="{{ route('student.courses.show', $course) }}" class="h-20 w-32 rounded-lg bg-primary-100 flex-shrink-0 overflow-hidden">
                @if($course->thumbnail_url)<img loading="lazy" decoding="async" src="{{ $course->thumbnail_url }}" alt="" class="w-full h-full object-cover">@endif
            </a>
            <div class="flex-1 min-w-0">
                <a href="{{ route('student.courses.show', $course) }}" class="font-semibold text-gray-900 hover:text-primary-600">{{ $course->title }}</a>
                <p class="text-xs text-gray-500 mt-1">
                    {{ $course->teacher->name ?? '' }} · enrolled {{ \App\Support\Regional::format($enrollment->enrolled_at, 'M j, Y') }}
                    @if($enrollment->completed_at) · completed {{ \App\Support\Regional::format($enrollment->completed_at, 'M j, Y') }} @endif
                </p>
                <div class="mt-3 flex items-center gap-3">
                    <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                        <div class="h-full rounded-full {{ $enrollment->isCompleted() ? 'bg-green-600' : 'bg-primary-600' }}" style="width: {{ $pct }}%"></div>
                    </div>
                    <span class="text-xs font-medium text-gray-600 w-10 text-right">{{ $pct }}%</span>
                </div>
            </div>
            <div class="flex-shrink-0">
                @if($enrollment->status === 'dropped')
                    <a href="{{ route('student.courses.show', $course) }}" class="inline-flex px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">Rejoin</a>
                @else
                    <a href="{{ route('student.courses.resume', $course) }}" class="inline-flex px-4 py-2 rounded-lg text-sm font-medium {{ $enrollment->isCompleted() ? 'bg-gray-100 text-gray-700 hover:bg-gray-200' : 'bg-primary-600 text-white hover:bg-primary-700' }}">
                        {{ $enrollment->isCompleted() ? 'Review' : ($pct > 0 ? 'Continue' : 'Start') }}
                    </a>
                @endif
            </div>
        </div>
        @empty
        <div class="p-12 text-center text-gray-500">
            Nothing here yet. <a href="{{ route('student.courses.index') }}" class="text-primary-600 hover:underline">Browse the catalog</a>.
        </div>
        @endforelse
    </div>
</div>
@endsection
