@extends('layouts.student')

@section('title', $class->title)

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500"><a href="{{ route('student.live-classes.index') }}" class="hover:text-primary-600">{{ __('Live Classes') }}</a> / <a href="{{ route('student.courses.show', $class->course) }}" class="hover:text-primary-600">{{ $class->course->title }}</a></nav>

    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-2xl font-bold text-gray-900">{{ $class->title }}</h2>
            @include('partials.live-class-state', ['class' => $class])
        </div>
        <p class="mt-1 text-gray-600">{{ $class->course->title }} · with {{ $class->creator->name ?? 'your teacher' }}</p>

        <dl class="mt-5 grid sm:grid-cols-3 gap-4 text-sm">
            <div><dt class="text-gray-500">When</dt><dd class="font-medium text-gray-900">@datetime($class->starts_at)</dd></div>
            <div><dt class="text-gray-500">Length</dt><dd class="font-medium text-gray-900">{{ $class->duration_minutes }} minutes</dd></div>
            <div><dt class="text-gray-500">Where</dt><dd class="font-medium text-gray-900">{{ $class->platformName() }}@if($class->meeting_code)<span class="block text-xs font-normal text-gray-600">{{ $class->meeting_code }}</span>@endif</dd></div>
        </dl>

        @if($class->description)<div class="mt-5 text-gray-700 leading-relaxed">{!! \App\Support\RichText::render($class->description) !!}</div>@endif

        <div class="mt-6 flex flex-wrap items-center gap-3">
            @if($class->canJoinNow())
                <form method="POST" action="{{ route('student.live-classes.join', $class) }}" target="_blank">
                    @csrf
                    <button type="submit" class="px-6 py-3 rounded-lg font-semibold text-white {{ $class->isLive() ? 'bg-red-600 hover:bg-red-700' : 'bg-primary-600 hover:bg-primary-700' }}">Join on {{ $class->platformName() }}</button>
                </form>
            @elseif($class->state() === 'upcoming')
                <button type="button" disabled class="px-6 py-3 rounded-lg font-semibold bg-gray-100 text-gray-500 cursor-not-allowed">Join opens @time($class->starts_at->copy()->subMinutes(\App\Models\LiveClass::JOIN_EARLY_MINUTES))</button>
            @endif
            @unless($class->hasEnded() || $class->isCancelled())
                <a href="{{ route('live-classes.calendar', $class) }}" class="px-4 py-3 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Add to calendar</a>
            @endunless
            @if($attendance?->status)
                <span class="px-3 py-1 rounded-full text-sm font-medium {{ \App\Models\LiveClassAttendance::badgeClasses($attendance->status) }}">Your attendance: {{ \App\Models\LiveClassAttendance::STATUSES[$attendance->status] }}</span>
            @endif
        </div>
        @if($class->isCancelled())
            <p class="mt-4 p-3 rounded-lg bg-gray-50 text-sm text-gray-700">This class was cancelled.</p>
        @endif
    </div>

    @if($class->hasRecording())
    <section class="bg-white rounded-lg shadow-sm p-6">
        <h3 class="text-lg font-semibold text-gray-900">Recording</h3>
        @if($class->recording_path)
            <video controls preload="metadata" class="mt-4 w-full rounded-lg bg-black" src="{{ $class->recordingFileUrl() }}"></video>
        @else
            <a href="{{ $class->recording_url }}" target="_blank" rel="noopener noreferrer" class="mt-4 inline-flex items-center gap-2 px-5 py-3 bg-violet-600 text-white rounded-lg font-semibold hover:bg-violet-700">▶ Watch the recording</a>
        @endif
    </section>
    @elseif($class->hasEnded() && ! $class->isCancelled())
    <p class="text-sm text-gray-500">No recording yet. You'll get a notification if your teacher adds one.</p>
    @endif
</div>
@endsection
