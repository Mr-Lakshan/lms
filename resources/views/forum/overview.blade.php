@extends($panelLayout ?? 'layouts.student')

@section('title', 'Discussions')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <div>
        <h2 class="text-3xl font-bold text-gray-900">Discussions</h2>
        <p class="mt-2 text-sm text-gray-600">{{ $isStaff ? 'Questions and conversations in the courses you look after.' : 'Ask questions and talk with your classmates and teachers.' }}</p>
    </div>

    @if($courses->isEmpty())
        <div class="bg-white rounded-lg shadow-sm p-10 text-center">
            <p class="text-gray-700 font-medium">No discussions yet</p>
            <p class="mt-1 text-sm text-gray-500">{{ $isStaff ? 'Your courses will appear here.' : 'Each course you enroll in has its own discussion.' }}</p>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach($courses as $course)
            <a href="{{ route('forum.index', $course) }}" class="block bg-white rounded-lg shadow-sm p-5 hover:shadow-md transition">
                <div class="flex items-start justify-between gap-3">
                    <h3 class="font-semibold text-gray-900">{{ $course->title }}</h3>
                    @if($isStaff && ! $course->forum_enabled)
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600 whitespace-nowrap">Turned off</span>
                    @elseif($isStaff && $course->unanswered_count)
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800 whitespace-nowrap">{{ $course->unanswered_count }} unanswered</span>
                    @endif
                </div>
                <p class="mt-2 text-sm text-gray-600">
                    {{ $course->topics_count }} {{ Str::plural('topic', $course->topics_count) }}
                    @if($course->last_activity_at)
                        · last activity {{ \Illuminate\Support\Carbon::parse($course->last_activity_at)->diffForHumans() }}
                    @endif
                </p>
            </a>
            @endforeach
        </div>

        @if($recent->isNotEmpty())
        <div class="bg-white rounded-lg shadow-sm overflow-hidden">
            <h3 class="px-5 py-4 border-b border-gray-100 font-semibold text-gray-900">Recent activity</h3>
            <ul class="divide-y divide-gray-100">
                @foreach($recent as $t)
                <li>
                    <a href="{{ route('forum.show', $t) }}" class="flex items-start gap-3 px-5 py-3 hover:bg-gray-50">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-gray-900 truncate">{{ $t->title }}</p>
                            <p class="text-xs text-gray-500 mt-0.5">{{ $t->course->title }} · {{ $t->replies_count }} {{ Str::plural('reply', $t->replies_count) }} · {{ $t->lastPoster->name ?? $t->author->name ?? 'Someone' }} {{ $t->last_activity_at?->diffForHumans() }}</p>
                        </div>
                        @if($t->isSolved())<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 whitespace-nowrap">Answered</span>@endif
                    </a>
                </li>
                @endforeach
            </ul>
        </div>
        @endif
    @endif
</div>
@endsection
