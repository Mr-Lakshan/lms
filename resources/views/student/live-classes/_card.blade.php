{{-- One upcoming class with its Join button. $class --}}
<div class="bg-white rounded-lg shadow-sm border {{ $class->isLive() ? 'border-red-300 ring-1 ring-red-200' : 'border-gray-200' }} p-5 flex flex-col sm:flex-row sm:items-center gap-4">
    <div class="w-16 shrink-0 text-center rounded-lg bg-primary-50 py-2">
        <p class="text-xs font-semibold uppercase text-primary-700">{{ \App\Support\Regional::format($class->starts_at, 'M') }}</p>
        <p class="text-2xl font-bold text-gray-900 leading-none">{{ \App\Support\Regional::format($class->starts_at, 'j') }}</p>
    </div>
    <div class="flex-1 min-w-0">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('student.live-classes.show', $class) }}" class="font-semibold text-gray-900 hover:text-primary-700">{{ $class->title }}</a>
            @include('partials.live-class-state', ['class' => $class])
        </div>
        <p class="text-sm text-gray-600 mt-0.5">{{ $class->course->title }} · @time($class->starts_at) · {{ $class->duration_minutes }} min · {{ $class->platformName() }}</p>
        @unless($class->isLive())<p class="text-xs text-gray-500 mt-0.5">Starts {{ $class->starts_at->diffForHumans() }}</p>@endunless
    </div>
    <div class="flex gap-2 shrink-0">
        @if($class->canJoinNow())
            <form method="POST" action="{{ route('student.live-classes.join', $class) }}" target="_blank">
                @csrf
                <button type="submit" class="px-5 py-2 rounded-lg text-sm font-semibold {{ $class->isLive() ? 'bg-red-600 hover:bg-red-700' : 'bg-primary-600 hover:bg-primary-700' }} text-white">Join</button>
            </form>
        @else
            <a href="{{ route('live-classes.calendar', $class) }}" class="px-3 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Add to calendar</a>
        @endif
    </div>
</div>
