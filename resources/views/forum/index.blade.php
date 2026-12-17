@extends($panelLayout ?? 'layouts.student')

@section('title', 'Discussion · ' . $course->title)

@section('content')
@php
    $tabs = ['all' => 'All', 'unanswered' => 'Unanswered', 'solved' => 'Answered', 'mine' => 'My topics'];
    $backUrl = $moderator ? route('admin.courses.content', $course) : route('student.courses.show', $course);
@endphp
<div class="max-w-5xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500">
        <a href="{{ route('forum.overview') }}" class="hover:text-primary-600">Discussions</a> /
        <a href="{{ $backUrl }}" class="hover:text-primary-600">{{ $course->title }}</a>
    </nav>

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Discussion</h2>
            <p class="mt-1 text-sm text-gray-600">{{ $course->title }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($moderator)
            <form method="POST" action="{{ route('forum.toggle', $course) }}">
                @csrf
                <button type="submit" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">{{ $course->forum_enabled ? 'Turn off discussion' : 'Turn on discussion' }}</button>
            </form>
            @endif
            @if($course->forum_enabled)
            <a href="{{ route('forum.create', $course) }}" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">New topic</a>
            @endif
        </div>
    </div>

    @unless($course->forum_enabled)
        <div class="p-4 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">Discussion is turned off for this course. Students can't open it until you turn it back on.</div>
    @endunless

    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            @foreach($tabs as $key => $label)
            <a href="{{ route('forum.index', array_filter(['course' => $course->id, 'filter' => $key === 'all' ? null : $key, 'q' => $search ?: null])) }}"
               class="px-4 py-2 rounded-lg text-sm font-medium {{ $filter === $key ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}">{{ $label }}</a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('forum.index', $course) }}" class="flex gap-2">
            @if($filter !== 'all')<input type="hidden" name="filter" value="{{ $filter }}">@endif
            <input type="search" name="q" value="{{ $search }}" placeholder="Search topics" aria-label="Search topics"
                   class="w-full md:w-64 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
            <button type="submit" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Search</button>
        </form>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <ul class="divide-y divide-gray-100">
            @forelse($topics as $topic)
            <li class="{{ $topic->is_hidden ? 'bg-gray-50' : '' }}">
                <a href="{{ route('forum.show', $topic) }}" class="flex gap-4 px-5 py-4 hover:bg-gray-50">
                    @include('forum._avatar', ['user' => $topic->author])
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            @if($topic->is_pinned)<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-primary-100 text-primary-800">Pinned</span>@endif
                            @if($topic->is_locked)<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-700">Locked</span>@endif
                            @if($topic->is_hidden)<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">Hidden</span>@endif
                            @if($topic->isSolved())<span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Answered</span>@endif
                            <span class="font-semibold text-gray-900 {{ $topic->is_hidden ? 'text-gray-500' : '' }}">{{ $topic->title }}</span>
                        </div>
                        <p class="text-sm text-gray-600 mt-1 line-clamp-1">{{ Str::limit($topic->body, 160) }}</p>
                        <p class="text-xs text-gray-400 mt-1">
                            {{ $topic->author->name ?? 'Deleted user' }} · {{ $topic->created_at->diffForHumans() }}
                            @if($topic->replies_count)
                                · last reply by {{ $topic->lastPoster->name ?? 'someone' }} {{ $topic->last_activity_at?->diffForHumans() }}
                            @endif
                        </p>
                    </div>
                    <div class="text-center shrink-0 w-16">
                        <p class="text-lg font-semibold {{ $topic->replies_count || $topic->is_locked ? 'text-gray-900' : 'text-amber-600' }}">{{ $topic->replies_count }}</p>
                        <p class="text-xs text-gray-500">{{ Str::plural('reply', $topic->replies_count) }}</p>
                    </div>
                </a>
            </li>
            @empty
            <li class="px-5 py-12 text-center">
                @if($search !== '' || $filter !== 'all')
                    <p class="text-gray-700 font-medium">No topics match.</p>
                    <a href="{{ route('forum.index', $course) }}" class="mt-2 inline-block text-sm text-primary-700 hover:underline">Show all topics</a>
                @else
                    <p class="text-gray-700 font-medium">No topics yet</p>
                    <p class="mt-1 text-sm text-gray-500">Start the conversation: ask a question or share something useful.</p>
                @endif
            </li>
            @endforelse
        </ul>
    </div>

    {{ $topics->links() }}
</div>
@endsection
