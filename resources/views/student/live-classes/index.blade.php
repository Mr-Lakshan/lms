@extends('layouts.student')

@section('title', 'Live classes')

@section('content')
<div class="max-w-5xl mx-auto space-y-8">
    <div>
        <h2 class="text-3xl font-bold text-gray-900">{{ __('Live Classes') }}</h2>
        <p class="mt-1 text-sm text-gray-600">Join your teachers live. The Join button opens {{ \App\Models\LiveClass::JOIN_EARLY_MINUTES }} minutes before each class, and joining from here marks your attendance.</p>
    </div>

    <section aria-labelledby="up-heading" class="space-y-3">
        <h3 id="up-heading" class="text-lg font-semibold text-gray-900">Coming up</h3>
        @forelse($upcoming as $class)
            @include('student.live-classes._card', ['class' => $class])
        @empty
            <div class="bg-white rounded-lg shadow-sm p-8 text-center text-sm text-gray-500">No live classes scheduled. You'll get a notification when your teacher adds one.</div>
        @endforelse
    </section>

    <section aria-labelledby="past-heading" class="bg-white rounded-lg shadow-sm overflow-hidden">
        <h3 id="past-heading" class="px-6 py-4 border-b border-gray-100 text-lg font-semibold text-gray-900">Past classes &amp; recordings</h3>
        <ul class="divide-y divide-gray-100">
            @forelse($past as $class)
            @php $status = $mine[$class->id] ?? null; @endphp
            <li>
                <a href="{{ route('student.live-classes.show', $class) }}" class="flex flex-col sm:flex-row sm:items-center gap-2 px-6 py-3 hover:bg-gray-50">
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-900">{{ $class->title }} @if($class->isCancelled())<span class="ml-1 text-xs text-gray-500">(cancelled)</span>@endif</p>
                        <p class="text-xs text-gray-500">{{ $class->course->title }} · @datetime($class->starts_at)</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if($class->hasRecording())<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-violet-100 text-violet-800">▶ Recording</span>@endif
                        @if(! $class->isCancelled())
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ \App\Models\LiveClassAttendance::badgeClasses($status) }}">{{ $status ? \App\Models\LiveClassAttendance::STATUSES[$status] : 'Not marked' }}</span>
                        @endif
                    </div>
                </a>
            </li>
            @empty
            <li class="px-6 py-8 text-center text-sm text-gray-500">No past classes yet.</li>
            @endforelse
        </ul>
        @if($past->hasPages())<div class="px-6 py-3 border-t border-gray-100">{{ $past->links() }}</div>@endif
    </section>
</div>
@endsection
