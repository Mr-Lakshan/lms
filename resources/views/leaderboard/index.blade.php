@extends($panelLayout ?? 'layouts.student')

@section('title', 'Leaderboard')

@section('content')
@php
    $periods = ['week' => 'This week', 'month' => 'This month', 'all' => 'All time'];
    $medals = [1 => '🥇', 2 => '🥈', 3 => '🥉'];
    $me = $me ?? null;
@endphp
<div class="max-w-4xl mx-auto space-y-6">
    @if(auth()->user()->role === 'org_admin')
        @include('orgadmin.gamification._tabs')
    @endif

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">{{ __('Leaderboard') }}</h2>
            <p class="mt-1 text-sm text-gray-600">Points earned {{ $courseId ? 'in ' . $courses->firstWhere('id', $courseId)?->title : 'across all courses' }}, {{ strtolower($periods[$period]) }}.</p>
        </div>
        @if($isStudent)
            <a href="{{ route('student.achievements') }}" class="text-sm font-medium text-primary-700 hover:underline">My achievements →</a>
        @endif
    </div>

    <form method="GET" action="{{ route('leaderboard') }}" class="flex flex-col sm:flex-row gap-3 sm:items-center sm:justify-between">
        <div class="inline-flex rounded-lg bg-white border border-gray-200 p-1" role="group" aria-label="Period">
            @foreach($periods as $key => $label)
            <a href="{{ route('leaderboard', array_filter(['period' => $key, 'course' => $courseId])) }}" @if($period === $key) aria-current="true" @endif
               class="px-3 py-1.5 rounded-md text-sm font-medium {{ $period === $key ? 'bg-primary-600 text-white' : 'text-gray-600 hover:bg-gray-50' }}">{{ $label }}</a>
            @endforeach
        </div>
        @if($courses->isNotEmpty())
        <div class="flex gap-2">
            <input type="hidden" name="period" value="{{ $period }}">
            <label for="course" class="sr-only">Course</label>
            <select id="course" name="course" onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                <option value="">All courses</option>
                @foreach($courses as $c)<option value="{{ $c->id }}" @selected($courseId === $c->id)>{{ $c->title }}</option>@endforeach
            </select>
            <noscript><button type="submit" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">Show</button></noscript>
        </div>
        @endif
    </form>

    @if($me)
    <div class="p-4 bg-primary-50 border border-primary-200 rounded-xl flex items-center justify-between gap-3 text-sm">
        <span class="text-primary-900">You're <strong>#{{ $me['rank'] }}</strong> of {{ $me['of'] }} with <strong>{{ number_format($me['points']) }}</strong> points.</span>
        <span class="text-primary-700">{{ $me['rank'] === 1 ? 'Top spot! 🏆' : 'Keep going!' }}</span>
    </div>
    @elseif($isStudent)
    <div class="p-4 bg-white border border-gray-200 rounded-xl text-sm text-gray-600">You don't have points {{ $period === 'all' ? 'yet' : strtolower($periods[$period]) }}. Complete a lesson to join the board.</div>
    @endif

    <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <caption class="sr-only">Leaderboard</caption>
            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                <tr><th scope="col" class="px-4 py-3 text-left w-16">Rank</th><th scope="col" class="px-4 py-3 text-left">Student</th><th scope="col" class="px-4 py-3 text-left hidden sm:table-cell">Level</th><th scope="col" class="px-4 py-3 text-right">Points</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($rows as $row)
                @php $isMe = $row['user']->id === auth()->id(); @endphp
                <tr class="{{ $isMe ? 'bg-primary-50' : '' }}">
                    <td class="px-4 py-3 font-semibold text-gray-700">{!! $medals[$row['rank']] ?? '#' . $row['rank'] !!}</td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-3">
                            <span class="w-8 h-8 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-xs font-semibold shrink-0" aria-hidden="true">{{ mb_strtoupper(mb_substr($row['user']->name, 0, 1)) }}</span>
                            <span class="font-medium text-gray-900">{{ $row['user']->name }}@if($isMe) <span class="text-xs font-normal text-primary-700">(you)</span>@endif</span>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-gray-600 hidden sm:table-cell">{{ $row['level']['number'] }} · {{ $row['level']['name'] }}</td>
                    <td class="px-4 py-3 text-right font-semibold text-gray-900">{{ number_format($row['points']) }}</td>
                </tr>
                @empty
                <tr><td colspan="4" class="px-4 py-12 text-center text-gray-500">No points earned {{ $period === 'all' ? 'yet' : strtolower($periods[$period]) }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
