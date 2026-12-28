@extends('layouts.teacher')

@section('title', 'Teacher Dashboard')

@section('content')
@php
    $pct = fn ($v) => (int) round((float) $v);
    $statusColor = fn ($s) => match ($s) {
        'published' => 'bg-green-100 text-green-800',
        'draft' => 'bg-amber-100 text-amber-800',
        default => 'bg-gray-100 text-gray-700',
    };
@endphp
<div class="space-y-8">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Welcome, {{ strtok($user->name, ' ') }}</h2>
            <p class="mt-2 text-sm text-gray-600">How your courses and students are doing today.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($user->organization?->gamificationEnabled())
            <a href="{{ route('leaderboard') }}" class="inline-flex items-center px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">🏆 {{ __('Leaderboard') }}</a>
            @endif
            @if(auth()->user()->hasPermission('announcements.send'))<a href="{{ route('admin.announcements.create') }}" class="inline-flex items-center px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Post announcement</a>@endif
            @if(auth()->user()->hasPermission('courses.create'))
            <a href="{{ route('admin.courses.create') }}" class="inline-flex items-center px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">New course</a>
            @endif
        </div>
    </div>

    @include('partials.announcements-panel')

    <!-- Stats -->
    <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        @foreach([
            ['label' => 'My courses', 'value' => $stats['total_courses'], 'hint' => $stats['published_courses'] . ' published · ' . $stats['draft_courses'] . ' draft'],
            ['label' => 'Students', 'value' => $stats['unique_students'], 'hint' => $stats['students'] . ' enrollments'],
            ['label' => 'Completion rate', 'value' => $stats['completion_rate'] . '%', 'hint' => 'of enrollments'],
            ['label' => 'Avg quiz score', 'value' => $stats['average_score'] . '%', 'hint' => 'graded attempts'],
            ['label' => 'Pass rate', 'value' => $stats['pass_rate'] . '%', 'hint' => 'graded attempts'],
            ['label' => 'To grade', 'value' => $stats['pending_grading'], 'hint' => 'waiting for review', 'url' => auth()->user()->hasPermission('grading') ? route('admin.grading.index') : null, 'alert' => $stats['pending_grading'] > 0],
        ] as $card)
        @php $tag = isset($card['url']) ? 'a' : 'div'; @endphp
        <{{ $tag }} @isset($card['url']) href="{{ $card['url'] }}" @endisset
            class="block bg-white rounded-lg shadow-sm border p-5 {{ !empty($card['alert']) ? 'border-amber-300 bg-amber-50 hover:bg-amber-100' : 'border-gray-200' }}">
            <p class="text-sm text-gray-500">{{ $card['label'] }}</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $card['value'] }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ $card['hint'] }}</p>
        </{{ $tag }}>
        @endforeach
    </div>

    <!-- My courses -->
    <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
            <h3 class="text-lg font-semibold text-gray-900">My Courses</h3>
            <a href="{{ route('admin.courses.index') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">Manage courses</a>
        </div>
        @if($courses->isEmpty())
            <div class="px-6 py-12 text-center">
                <p class="text-gray-600">You don't have any courses yet.</p>
                @if(auth()->user()->hasPermission('courses.create'))
                <a href="{{ route('admin.courses.create') }}" class="mt-3 inline-block text-sm font-medium text-primary-600 hover:text-primary-700">Create your first course</a>
                @endif
            </div>
        @else
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-cream-500">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Course</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Content</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Students</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Avg progress</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Completed</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @foreach($courses as $course)
                    @php $avg = $pct($course->average_progress); @endphp
                    <tr class="hover:bg-cream-100">
                        <td class="px-6 py-4">
                            <a href="{{ route('admin.courses.content', $course->id) }}" class="text-sm font-semibold text-gray-900 hover:text-primary-700">{{ $course->title }}</a>
                            <div class="text-xs text-gray-500 capitalize">{{ $course->level }}</div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusColor($course->status) }}">{{ ucfirst($course->status) }}</span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{{ $course->chapters_count }} ch · {{ $course->lessons_count }} lessons</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{{ $course->students_count }}</td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center gap-2 w-32">
                                <div class="flex-1 h-2 bg-gray-200 rounded-full overflow-hidden"><div class="h-2 bg-primary-600" style="width: {{ $avg }}%"></div></div>
                                <span class="text-xs text-gray-600 w-9 text-right">{{ $avg }}%</span>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                            {{ $course->completed_count }}
                            @if($course->students_count)<span class="text-xs text-gray-400">({{ round($course->completed_count / $course->students_count * 100) }}%)</span>@endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                            @if(auth()->user()->hasPermission('reports.view'))<a href="{{ route('admin.reports.course', $course->id) }}" class="font-medium text-primary-600 hover:text-primary-700">Report</a>@endif
                            <a href="{{ route('admin.courses.students', $course->id) }}" class="ml-3 font-medium text-primary-600 hover:text-primary-700">Students</a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Pending grading -->
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                <h3 class="text-lg font-semibold text-gray-900">Waiting for grading</h3>
                @if(auth()->user()->hasPermission('grading'))<a href="{{ route('admin.grading.index') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">Open grading</a>@endif
            </div>
            <ul class="divide-y divide-gray-100">
                @forelse($pending_attempts as $item)
                <li class="px-6 py-3 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900 truncate">{{ $item['name'] }}</p>
                        <p class="text-xs text-gray-500 truncate">
                            <span class="font-medium {{ $item['type'] === 'Assignment' ? 'text-teal-700' : 'text-purple-700' }}">{{ $item['type'] }}</span>
                            · {{ $item['title'] }} · submitted {{ optional($item['when'])->diffForHumans() }}
                            @if($item['late'])<span class="text-red-600 font-medium">· late</span>@endif
                        </p>
                    </div>
                    <a href="{{ $item['url'] }}" class="shrink-0 px-3 py-1.5 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700">Grade</a>
                </li>
                @empty
                <li class="px-6 py-8 text-center text-sm text-gray-500">Nothing to grade. You're all caught up.</li>
                @endforelse
            </ul>
        </section>

        <!-- Needs attention -->
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Students who may need a nudge</h3>
                <p class="text-xs text-gray-500">Active students who haven't opened their course in 7+ days.</p>
            </div>
            <ul class="divide-y divide-gray-100">
                @forelse($needs_attention as $enrollment)
                <li class="px-6 py-3 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <a href="{{ route('admin.courses.students.show', [$enrollment->course_id, $enrollment->user_id]) }}" class="text-sm font-medium text-gray-900 hover:text-primary-700 truncate block">{{ $enrollment->user?->name }}</a>
                        <p class="text-xs text-gray-500 truncate">
                            {{ $enrollment->course?->title }} · {{ $pct($enrollment->progress_percentage) }}% ·
                            {{ $enrollment->last_accessed_at ? 'last seen ' . $enrollment->last_accessed_at->diffForHumans() : 'not started yet' }}
                        </p>
                    </div>
                    <a href="{{ route('messages.create', ['to' => $enrollment->user_id, 'course' => $enrollment->course_id]) }}" class="shrink-0 px-3 py-1.5 text-sm font-medium text-primary-700 border border-primary-200 rounded-lg hover:bg-primary-50">Message</a>
                </li>
                @empty
                <li class="px-6 py-8 text-center text-sm text-gray-500">Everyone is keeping up.</li>
                @endforelse
            </ul>
        </section>

        <!-- Recent enrollments -->
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Recent enrollments</h3>
            </div>
            <ul class="divide-y divide-gray-100">
                @forelse($recent_enrollments as $enrollment)
                <li class="px-6 py-3 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <a href="{{ route('admin.courses.students.show', [$enrollment->course_id, $enrollment->user_id]) }}" class="text-sm font-medium text-gray-900 hover:text-primary-700 truncate block">{{ $enrollment->user?->name }}</a>
                        <p class="text-xs text-gray-500 truncate">{{ $enrollment->course?->title }} · {{ optional($enrollment->enrolled_at)->diffForHumans() }}</p>
                    </div>
                    <span class="shrink-0 text-xs font-medium text-gray-600">{{ $pct($enrollment->progress_percentage) }}%</span>
                </li>
                @empty
                <li class="px-6 py-8 text-center text-sm text-gray-500">No enrollments yet.</li>
                @endforelse
            </ul>
        </section>

        <!-- Top students -->
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Top quiz performers</h3>
            </div>
            <ul class="divide-y divide-gray-100">
                @forelse($top_students as $student)
                <li class="px-6 py-3 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900 truncate">{{ $student->name }}</p>
                        <p class="text-xs text-gray-500">{{ $student->attempts_count }} graded {{ \Illuminate\Support\Str::plural('attempt', $student->attempts_count) }}</p>
                    </div>
                    <span class="shrink-0 text-sm font-semibold text-gray-900">{{ round($student->avg_score, 1) }}%</span>
                </li>
                @empty
                <li class="px-6 py-8 text-center text-sm text-gray-500">No graded quizzes yet.</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
@endsection
