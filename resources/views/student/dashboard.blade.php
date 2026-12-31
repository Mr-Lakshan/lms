@extends('layouts.student')

@section('title', 'Dashboard')

@section('content')
@php
    $pct = fn ($e) => (int) round((float) $e->progress_percentage);
@endphp
<div class="space-y-8">
    <!-- Welcome -->
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Welcome back, {{ strtok($user->name, ' ') }}!</h2>
            <p class="mt-2 text-sm text-gray-600">Pick up where you left off, or find something new to learn.</p>
        </div>
        <a href="{{ route('student.courses.index') }}" class="inline-flex items-center justify-center px-5 py-2.5 bg-primary-600 text-white rounded-lg font-medium hover:bg-primary-700">
            Browse courses
            @if($stats['available_courses'])<span class="ml-2 px-2 py-0.5 rounded-full bg-white/20 text-xs">{{ $stats['available_courses'] }} new</span>@endif
        </a>
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        @foreach([
            ['label' => 'In progress', 'value' => $stats['enrolled']],
            ['label' => 'Completed', 'value' => $stats['completed']],
            ['label' => 'Certificates', 'value' => $stats['certificates']],
            ['label' => 'Lessons done', 'value' => $stats['lessons_completed']],
            ['label' => 'Avg quiz score', 'value' => $stats['average_score'] . '%'],
        ] as $card)
        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="text-sm text-gray-500">{{ $card['label'] }}</p>
            <p class="text-2xl font-semibold text-gray-900">{{ $card['value'] }}</p>
        </div>
        @endforeach
    </div>

    @include('partials.announcements-panel')

    @if($liveClasses->isNotEmpty())
    <!-- Next live classes -->
    <section aria-labelledby="live-heading" class="space-y-3">
        <div class="flex items-center justify-between">
            <h3 id="live-heading" class="text-xl font-semibold text-gray-900">{{ __('Live Classes') }}</h3>
            <a href="{{ route('student.live-classes.index') }}" class="text-sm font-medium text-primary-700 hover:underline">All</a>
        </div>
        @foreach($liveClasses as $class)
            @include('student.live-classes._card', ['class' => $class])
        @endforeach
    </section>
    @endif

    @if($gamification)
    <!-- Points, level, streak, badges -->
    @php $g = $gamification; @endphp
    <div class="bg-white rounded-lg shadow-sm p-5 grid gap-5 md:grid-cols-[1.4fr_1fr_1.2fr] md:items-center">
        <div>
            <div class="flex items-baseline justify-between gap-3">
                <p class="text-sm text-gray-500">Level {{ $g['level']['number'] }} · <span class="font-semibold text-gray-900">{{ $g['level']['name'] }}</span></p>
                <p class="text-sm font-semibold text-gray-900">{{ number_format($g['points']) }} pts</p>
            </div>
            <div class="mt-2 h-2 rounded-full bg-gray-100" role="progressbar" aria-valuenow="{{ $g['level']['progress'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progress to the next level">
                <div class="h-2 rounded-full bg-primary-600" style="width: {{ $g['level']['progress'] }}%"></div>
            </div>
            <p class="mt-1.5 text-xs text-gray-500">{{ $g['level']['next_name'] ? number_format($g['level']['to_next']) . ' points to ' . $g['level']['next_name'] : 'Top level reached 🎉' }}</p>
        </div>
        <div class="flex gap-6 md:justify-center text-sm">
            <div><p class="text-gray-500">Streak</p><p class="text-lg font-bold text-gray-900">🔥 {{ $g['streak'] }}</p></div>
            @if($g['show_leaderboard'])
            <div><p class="text-gray-500">This week</p><p class="text-lg font-bold text-gray-900">{{ $g['rank'] ? '#' . $g['rank']['rank'] : '—' }}</p></div>
            @endif
        </div>
        <div class="flex items-center justify-between gap-3">
            <div class="flex -space-x-1">
                @forelse($g['badges'] as $badge)
                    <span title="{{ $badge->name }}">@include('partials.badge-icon', ['badge' => $badge, 'size' => 'sm'])</span>
                @empty
                    <span class="text-sm text-gray-500">No badges yet</span>
                @endforelse
            </div>
            <div class="flex flex-col items-end gap-1 text-sm">
                <a href="{{ route('student.achievements') }}" class="font-medium text-primary-700 hover:underline whitespace-nowrap">{{ __('Achievements') }} ({{ $g['badge_count'] }})</a>
                @if($g['show_leaderboard'])<a href="{{ route('leaderboard') }}" class="text-gray-600 hover:text-primary-700 hover:underline whitespace-nowrap">{{ __('Leaderboard') }}</a>@endif
            </div>
        </div>
    </div>
    @endif

    <!-- My courses -->
    <section>
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-semibold text-gray-900">My Courses</h3>
            <a href="{{ route('student.courses.mine', ['status' => 'all']) }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">View all</a>
        </div>

        @if($enrollments->isEmpty())
            <div class="bg-white rounded-lg shadow-sm p-10 text-center">
                <p class="text-gray-600">You haven't enrolled in a course yet.</p>
                <a href="{{ route('student.courses.index') }}" class="mt-4 inline-flex px-5 py-2.5 bg-primary-600 text-white rounded-lg font-medium hover:bg-primary-700">Find a course</a>
            </div>
        @else
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach($enrollments->take(6) as $enrollment)
            @php $course = $enrollment->course; @endphp
            <div class="bg-white rounded-lg shadow-sm overflow-hidden flex flex-col">
                <a href="{{ route('student.courses.show', $course) }}" class="block h-32 bg-primary-100 relative">
                    @if($course->thumbnail_url)
                        <img loading="lazy" decoding="async" src="{{ $course->thumbnail_url }}" alt="" class="w-full h-full object-cover">
                    @endif
                    @if($enrollment->isCompleted())
                        <span class="absolute top-3 right-3 px-2.5 py-1 rounded-full text-xs font-semibold bg-green-600 text-white">Completed</span>
                    @endif
                </a>
                <div class="p-5 flex-1 flex flex-col">
                    <a href="{{ route('student.courses.show', $course) }}" class="font-semibold text-gray-900 hover:text-primary-600 line-clamp-2">{{ $course->title }}</a>
                    <p class="text-xs text-gray-500 mt-1">{{ $course->teacher->name ?? '' }}</p>
                    <div class="mt-4">
                        <div class="flex justify-between text-xs text-gray-500 mb-1">
                            <span>{{ $pct($enrollment) }}% complete</span>
                            @if($enrollment->last_accessed_at)<span>{{ $enrollment->last_accessed_at->diffForHumans() }}</span>@endif
                        </div>
                        <div class="h-2 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full rounded-full {{ $enrollment->isCompleted() ? 'bg-green-600' : 'bg-primary-600' }}" style="width: {{ $pct($enrollment) }}%"></div>
                        </div>
                    </div>
                    @if($enrollment->lastLesson && ! $enrollment->isCompleted())
                        <p class="mt-3 text-xs text-gray-500 truncate">Last: {{ $enrollment->lastLesson->title }}</p>
                    @endif
                    <div class="mt-auto pt-4">
                        <a href="{{ route('student.courses.resume', $course) }}"
                            class="block text-center px-4 py-2 rounded-lg text-sm font-medium {{ $enrollment->isCompleted() ? 'bg-gray-100 text-gray-700 hover:bg-gray-200' : 'bg-primary-600 text-white hover:bg-primary-700' }}">
                            {{ $enrollment->isCompleted() ? 'Review course' : ($pct($enrollment) > 0 ? 'Continue' : 'Start course') }}
                        </a>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
        @endif
    </section>

    @include('student.partials.recommendations', ['recommendations' => $recommendations])

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Work to do: assignments (by deadline) and quizzes -->
        <section class="bg-white rounded-lg shadow-sm p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-gray-900">Coming up</h3>
                <a href="{{ route('student.assignments.index') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">All assignments</a>
            </div>
            <div class="divide-y divide-gray-100">
                @foreach($upcoming_assignments as $assignment)
                    @php $returned = $assignment->submissions->first()?->isReturned(); @endphp
                    <a href="{{ route('student.courses.lesson', [$assignment->course_id, $assignment->lesson_id]) }}#submission" class="py-3 flex items-center justify-between gap-3 hover:bg-gray-50 -mx-2 px-2 rounded">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900 truncate">{{ $assignment->title }}</p>
                            <p class="text-xs text-gray-500 truncate">Assignment · {{ $assignment->course->title ?? '' }}</p>
                        </div>
                        @if($returned)
                            <span class="text-xs font-semibold text-blue-700 flex-shrink-0">Returned</span>
                        @elseif($assignment->isPastDue())
                            <span class="text-xs font-semibold text-red-700 flex-shrink-0">Overdue</span>
                        @elseif($assignment->due_at)
                            <span class="text-xs font-semibold flex-shrink-0 {{ $assignment->due_at->lt(now()->addDays(2)) ? 'text-amber-700' : 'text-gray-500' }}">Due {{ \App\Support\Regional::format($assignment->due_at, 'M j') }}</span>
                        @else
                            <span class="text-xs font-semibold text-gray-500 flex-shrink-0">To do</span>
                        @endif
                    </a>
                @endforeach
                @forelse($upcoming_quizzes as $quiz)
                    @php
                        $url = $quiz->lesson_id
                            ? route('student.courses.lesson', [$quiz->course_id, $quiz->lesson_id])
                            : route('student.courses.quiz', [$quiz->course_id, $quiz->id]);
                    @endphp
                    <a href="{{ $url }}" class="py-3 flex items-center justify-between gap-3 hover:bg-gray-50 -mx-2 px-2 rounded">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900 truncate">{{ $quiz->title }}</p>
                            <p class="text-xs text-gray-500 truncate">{{ $quiz->course->title ?? '' }} · {{ $quiz->questions_count }} questions{{ $quiz->time_limit ? ' · ' . $quiz->formatted_time_limit : '' }}</p>
                        </div>
                        @if($quiz->user_pending)
                            <span class="text-xs font-semibold text-amber-700 flex-shrink-0">Awaiting review</span>
                        @elseif($quiz->user_in_progress)
                            <span class="text-xs font-semibold text-primary-700 flex-shrink-0">Resume</span>
                        @else
                            <span class="text-xs font-semibold text-gray-500 flex-shrink-0">To do</span>
                        @endif
                    </a>
                @empty
                    @if($upcoming_assignments->isEmpty())
                    <p class="py-6 text-center text-sm text-gray-500">Nothing due. Nice work!</p>
                    @endif
                @endforelse
            </div>
        </section>

        <!-- Recent activity -->
        <section class="bg-white rounded-lg shadow-sm p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Recent activity</h3>
            <ol class="space-y-4">
                @forelse($recent_activity as $item)
                <li class="flex gap-3">
                    <span class="mt-1 h-2.5 w-2.5 rounded-full flex-shrink-0
                        @switch($item['icon'])
                            @case('done') bg-green-500 @break
                            @case('pass') bg-green-500 @break
                            @case('fail') bg-red-500 @break
                            @case('pending') bg-amber-500 @break
                            @default bg-gray-300
                        @endswitch"></span>
                    <a href="{{ $item['url'] }}" class="min-w-0 group">
                        <p class="text-sm text-gray-900 group-hover:text-primary-600 truncate">{{ $item['text'] }}</p>
                        <p class="text-xs text-gray-500 truncate">{{ $item['sub'] }} · {{ $item['when']->diffForHumans() }}</p>
                    </a>
                </li>
                @empty
                <li class="py-6 text-center text-sm text-gray-500">No activity yet.</li>
                @endforelse
            </ol>
        </section>

        <!-- Certificates -->
        <section class="bg-white rounded-lg shadow-sm p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-gray-900">Certificates</h3>
                <a href="{{ route('student.certificates.index') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">All</a>
            </div>
            <div class="space-y-3">
                @forelse($certificates as $certificate)
                <a href="{{ route('student.certificates.show', $certificate) }}" class="flex items-center gap-3 p-3 rounded-lg border border-gray-100 hover:border-primary-300">
                    <div class="h-10 w-10 rounded-lg bg-amber-100 flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/></svg>
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900 truncate">{{ $certificate->course_title }}</p>
                        <p class="text-xs text-gray-500">{{ \App\Support\Regional::format($certificate->issued_at, 'M j, Y') }}</p>
                    </div>
                </a>
                @empty
                <p class="py-6 text-center text-sm text-gray-500">Complete a course to earn your first certificate.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
