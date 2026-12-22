@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Live classes')

@section('content')
@php $tabs = ['upcoming' => 'Upcoming', 'past' => 'Past', 'cancelled' => 'Cancelled']; @endphp
<div class="max-w-6xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Live classes</h2>
            <p class="mt-1 text-sm text-gray-600">Schedule Zoom, Google Meet or Teams sessions, take attendance and share recordings.</p>
        </div>
        <a href="{{ route('admin.live-classes.create', array_filter(['course' => $courseId])) }}" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700 text-center">Schedule a class</a>
    </div>

    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            @foreach($tabs as $key => $label)
            <a href="{{ route('admin.live-classes.index', array_filter(['tab' => $key === 'upcoming' ? null : $key, 'course' => $courseId])) }}"
               class="px-4 py-2 rounded-lg text-sm font-medium {{ $tab === $key ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}">{{ $label }}</a>
            @endforeach
        </div>
        @if($courses->count() > 1)
        <form method="GET" action="{{ route('admin.live-classes.index') }}">
            @if($tab !== 'upcoming')<input type="hidden" name="tab" value="{{ $tab }}">@endif
            <label for="course" class="sr-only">Course</label>
            <select id="course" name="course" onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                <option value="">All courses</option>
                @foreach($courses as $c)<option value="{{ $c->id }}" @selected($courseId === $c->id)>{{ $c->title }}</option>@endforeach
            </select>
        </form>
        @endif
    </div>

    <div class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-100">
        @forelse($classes as $class)
        <a href="{{ route('admin.live-classes.show', $class) }}" class="flex flex-col sm:flex-row sm:items-center gap-3 p-4 sm:p-5 hover:bg-gray-50">
            <div class="w-16 shrink-0 text-center rounded-lg bg-primary-50 py-2">
                <p class="text-xs font-semibold uppercase text-primary-700">{{ \App\Support\Regional::format($class->starts_at, 'M') }}</p>
                <p class="text-2xl font-bold text-gray-900 leading-none">{{ \App\Support\Regional::format($class->starts_at, 'j') }}</p>
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="font-semibold text-gray-900">{{ $class->title }}</p>
                    @include('partials.live-class-state', ['class' => $class])
                    @if($class->hasRecording())<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-violet-100 text-violet-800">Recording</span>@endif
                </div>
                <p class="text-sm text-gray-600 mt-0.5">{{ $class->course->title }} · @time($class->starts_at) · {{ $class->duration_minutes }} min · {{ $class->platformName() }}</p>
            </div>
            @if($class->hasEnded() && ! $class->isCancelled())
            <p class="text-sm text-gray-600 shrink-0">{{ $class->attended_count }} attended</p>
            @endif
        </a>
        @empty
        <div class="p-12 text-center">
            <p class="text-gray-700 font-medium">{{ $tab === 'upcoming' ? 'No upcoming live classes' : 'Nothing here yet' }}</p>
            @if($tab === 'upcoming')<p class="mt-1 text-sm text-gray-500">Schedule one and students get a notification and a reminder an hour before.</p>@endif
        </div>
        @endforelse
    </div>

    {{ $classes->links() }}
</div>
@endsection
