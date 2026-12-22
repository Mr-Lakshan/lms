@extends('layouts.orgadmin')

@section('title', 'Gamification')

@section('content')
@php
    $base = 'block px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    $field = $base . ' w-full';
    $levels = old('levels', collect($settings['levels'])->map(fn ($l) => ['min' => $l[0], 'name' => $l[1]])->all());
    $levels = array_pad(array_values($levels), max(count($levels) + 2, 10), ['min' => null, 'name' => null]);
    $pointHelp = [
        'lesson_completed' => 'Each lesson, once.',
        'quiz_passed' => 'First pass of each quiz.',
        'quiz_perfect' => 'Extra, for scoring 100%.',
        'assignment_on_time' => 'Handed in before the due date.',
        'course_completed' => 'Finishing every lesson of a course.',
        'forum_post' => 'New topic or reply in a course discussion.',
        'forum_answer' => 'Their reply is marked as the answer.',
    ];
@endphp
<div class="max-w-5xl mx-auto">
    @include('orgadmin.gamification._tabs')

    <div class="mb-6">
        <h2 class="text-3xl font-bold text-gray-900">Gamification</h2>
        <p class="mt-2 text-sm text-gray-600">Points, levels, badges and rewards that keep students motivated. Only students earn points.</p>
    </div>


    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        @foreach([['Points earned', number_format($stats['points'])], ['Students with points', number_format($stats['players'])], ['Badges given', number_format($stats['badges'])], ['Reward requests waiting', $stats['pending']]] as [$label, $value])
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
            <p class="text-sm text-gray-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-bold text-gray-900">{{ $value }}</p>
        </div>
        @endforeach
    </div>

    <form method="POST" action="{{ route('admin.gamification.settings.update') }}" class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-100">
        @csrf @method('PUT')

        <div class="p-6 space-y-4">
            <h3 class="text-lg font-semibold text-gray-900">On / off</h3>
            <label class="flex items-start gap-3">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked(old('enabled', $settings['enabled']))>
                <span><span class="block text-sm font-medium text-gray-900">Turn on gamification</span><span class="block text-sm text-gray-500">Students earn points and badges, and see their level on the dashboard. Turning it off hides everything; earned points are kept.</span></span>
            </label>
            <label class="flex items-start gap-3">
                <input type="hidden" name="show_leaderboard" value="0">
                <input type="checkbox" name="show_leaderboard" value="1" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked(old('show_leaderboard', $settings['show_leaderboard']))>
                <span><span class="block text-sm font-medium text-gray-900">Show the leaderboard to students</span><span class="block text-sm text-gray-500">Students see the top learners by name. Staff can always see it.</span></span>
            </label>
        </div>

        <div class="p-6">
            <h3 class="text-lg font-semibold text-gray-900">Points</h3>
            <p class="text-sm text-gray-500 mb-4">How many points each action is worth. 0 = no points (it still counts towards badges).</p>
            <div class="grid sm:grid-cols-2 gap-x-8 gap-y-4">
                @foreach($settings['points'] as $key => $value)
                <div class="flex items-center justify-between gap-4">
                    <label for="p_{{ $key }}" class="text-sm"><span class="block font-medium text-gray-800">{{ $labels[$key] ?? $key }}</span><span class="block text-xs text-gray-500">{{ $pointHelp[$key] ?? '' }}</span></label>
                    <input id="p_{{ $key }}" type="number" name="points[{{ $key }}]" min="0" max="10000" value="{{ old("points.$key", $value) }}" class="{{ $base }} w-24 shrink-0 text-right">
                </div>
                @endforeach
                <div class="flex items-center justify-between gap-4">
                    <label for="forum_daily_cap" class="text-sm"><span class="block font-medium text-gray-800">Daily limit for discussion points</span><span class="block text-xs text-gray-500">Stops points from spam posting.</span></label>
                    <input id="forum_daily_cap" type="number" name="forum_daily_cap" min="0" max="1000" value="{{ old('forum_daily_cap', $settings['forum_daily_cap']) }}" class="{{ $base }} w-24 shrink-0 text-right">
                </div>
            </div>
        </div>

        <div class="p-6">
            <h3 class="text-lg font-semibold text-gray-900">Levels</h3>
            <p class="text-sm text-gray-500 mb-4">Students move up a level when their total points reach the number. The first level always starts at 0. Leave a row empty to remove it.</p>
            <div class="grid sm:grid-cols-2 gap-x-8 gap-y-2">
                @foreach($levels as $i => $level)
                <div class="flex items-center gap-2">
                    <span class="w-16 shrink-0 text-xs font-semibold text-gray-500 whitespace-nowrap">Level {{ $i + 1 }}</span>
                    <input type="text" name="levels[{{ $i }}][name]" value="{{ $level['name'] }}" maxlength="40" placeholder="Name" aria-label="Level {{ $i + 1 }} name" class="{{ $field }}">
                    <input type="number" name="levels[{{ $i }}][min]" value="{{ $level['min'] }}" min="0" placeholder="Points" aria-label="Level {{ $i + 1 }} points" class="{{ $base }} w-28 shrink-0 text-right" @if($i === 0) readonly @endif>
                </div>
                @endforeach
            </div>
        </div>

        <div class="p-6 flex justify-end">
            <button type="submit" class="px-5 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Save gamification settings</button>
        </div>
    </form>

    <div class="mt-6 bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <h3 class="text-lg font-semibold text-gray-900">Give or take points</h3>
        <p class="text-sm text-gray-500 mb-4">A bonus for great work, or a correction. The student sees the reason in their points history.</p>
        <form method="POST" action="{{ route('admin.gamification.points.adjust') }}" class="grid sm:grid-cols-[1fr_120px_1fr_auto] gap-3 items-end">
            @csrf
            <div>
                <label for="adj_user" class="block text-sm font-medium text-gray-700 mb-1">Student</label>
                <select id="adj_user" name="user_id" required class="{{ $field }}">
                    <option value="">Choose…</option>
                    @foreach($students as $s)<option value="{{ $s->id }}" @selected(old('user_id') == $s->id)>{{ $s->name }} ({{ number_format($s->points) }} pts)</option>@endforeach
                </select>
            </div>
            <div>
                <label for="adj_points" class="block text-sm font-medium text-gray-700 mb-1">Points</label>
                <input id="adj_points" type="number" name="points" required value="{{ old('points') }}" placeholder="e.g. 50 or -20" class="{{ $field }}">
            </div>
            <div>
                <label for="adj_reason" class="block text-sm font-medium text-gray-700 mb-1">Reason</label>
                <input id="adj_reason" type="text" name="reason" required maxlength="200" value="{{ old('reason') }}" placeholder="Helped classmates in the workshop" class="{{ $field }}">
            </div>
            <button type="submit" class="px-4 py-2 bg-white border border-gray-300 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Save</button>
        </form>
    </div>
</div>
@endsection
