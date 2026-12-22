@extends('layouts.student')

@section('title', 'Achievements')

@section('content')
<div class="max-w-6xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">{{ __('Achievements') }}</h2>
            <p class="mt-1 text-sm text-gray-600">Earn points by learning, collect badges and level up.</p>
        </div>
        <div class="flex gap-2">
            @if($showLeaderboard)<a href="{{ route('leaderboard') }}" class="px-4 py-2 bg-white border border-gray-300 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">{{ __('Leaderboard') }}</a>@endif
            @if($hasRewards)<a href="{{ route('student.rewards') }}" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">{{ __('Rewards') }}</a>@endif
        </div>
    </div>

    {{-- Level --}}
    <div class="grid lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 bg-gradient-to-br from-primary-700 to-primary-900 text-white rounded-xl shadow-sm p-6">
            <p class="text-sm text-primary-100">Level {{ $level['number'] }} of {{ $level['total'] }}</p>
            <p class="text-3xl font-bold mt-1">{{ $level['name'] }}</p>
            <div class="mt-5 flex items-end justify-between text-sm">
                <span><span class="text-2xl font-bold">{{ number_format($user->points) }}</span> points earned</span>
                @if($level['next_name'])
                    <span class="text-primary-100">{{ number_format($level['to_next']) }} to {{ $level['next_name'] }}</span>
                @else
                    <span class="text-primary-100">Top level reached 🎉</span>
                @endif
            </div>
            <div class="mt-2 h-2.5 rounded-full bg-white/20" role="progressbar" aria-valuenow="{{ $level['progress'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progress to the next level">
                <div class="h-2.5 rounded-full bg-white" style="width: {{ $level['progress'] }}%"></div>
            </div>
        </div>
        <div class="grid grid-cols-2 lg:grid-cols-1 gap-4">
            <div class="bg-white rounded-xl shadow-sm p-5">
                <p class="text-sm text-gray-500">Learning streak</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">🔥 {{ $streak }} {{ Str::plural('day', $streak) }}</p>
                <p class="text-xs text-gray-500">Best: {{ $user->best_streak }} {{ Str::plural('day', $user->best_streak) }}</p>
            </div>
            <div class="bg-white rounded-xl shadow-sm p-5">
                <p class="text-sm text-gray-500">{{ $showLeaderboard ? 'Your rank' : 'Points to spend' }}</p>
                @if($showLeaderboard)
                    <p class="mt-1 text-2xl font-bold text-gray-900">{{ $rankAll ? '#' . $rankAll['rank'] : '—' }}</p>
                    <p class="text-xs text-gray-500">{{ $rankWeek ? '#' . $rankWeek['rank'] . ' this week' : 'No points this week yet' }} · {{ number_format($balance) }} to spend</p>
                @else
                    <p class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($balance) }}</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Badges --}}
    <section id="badges" class="bg-white rounded-xl shadow-sm p-6 scroll-mt-6">
        @php $earnedCount = $badges->whereNotNull('earned_at')->count(); @endphp
        <h3 class="text-lg font-semibold text-gray-900">Badges <span class="text-sm font-normal text-gray-500">{{ $earnedCount }} of {{ $badges->count() }}</span></h3>
        <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($badges as $row)
            @php $b = $row['badge']; $earned = (bool) $row['earned_at']; @endphp
            <div class="flex items-center gap-3 p-3 rounded-lg border {{ $earned ? 'border-gray-200' : 'border-dashed border-gray-200 bg-gray-50/60' }}">
                @include('partials.badge-icon', ['badge' => $b, 'locked' => ! $earned])
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold {{ $earned ? 'text-gray-900' : 'text-gray-600' }}">{{ $b->name }}</p>
                    <p class="text-xs text-gray-500">{{ $b->description }}</p>
                    @if($earned)
                        <p class="text-xs text-green-700 mt-0.5">Earned @date($row['earned_at'])</p>
                    @elseif($b->isAutomatic())
                        <div class="mt-1.5 flex items-center gap-2">
                            <div class="h-1.5 flex-1 rounded-full bg-gray-200"><div class="h-1.5 rounded-full bg-primary-500" style="width: {{ $row['percent'] }}%"></div></div>
                            <span class="text-[11px] text-gray-500 whitespace-nowrap">{{ number_format($row['current']) }}/{{ number_format($row['target']) }}</span>
                        </div>
                    @else
                        <p class="text-xs text-gray-400 mt-0.5">Given by your teachers</p>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
    </section>

    <div class="grid lg:grid-cols-3 gap-6">
        {{-- History --}}
        <section class="lg:col-span-2 bg-white rounded-xl shadow-sm overflow-hidden">
            <h3 class="px-6 py-4 border-b border-gray-100 text-lg font-semibold text-gray-900">Points history</h3>
            <ul class="divide-y divide-gray-100">
                @forelse($history as $tx)
                <li class="px-6 py-3 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-sm text-gray-900">{{ $tx->label() }}</p>
                        <p class="text-xs text-gray-500">{{ $tx->course?->title ? $tx->course->title . ' · ' : '' }}{{ $tx->created_at?->diffForHumans() }}</p>
                    </div>
                    <span class="text-sm font-semibold whitespace-nowrap {{ $tx->points > 0 ? 'text-green-700' : ($tx->points < 0 ? 'text-red-600' : 'text-gray-400') }}">{{ $tx->points > 0 ? '+' : '' }}{{ number_format($tx->points) }}</span>
                </li>
                @empty
                <li class="px-6 py-10 text-center text-sm text-gray-500">No points yet. Complete a lesson to earn your first ones!</li>
                @endforelse
            </ul>
            @if($history->hasPages())<div class="px-6 py-3 border-t border-gray-100">{{ $history->links() }}</div>@endif
        </section>

        {{-- How to earn --}}
        <section class="bg-white rounded-xl shadow-sm p-6 self-start">
            <h3 class="text-lg font-semibold text-gray-900">How to earn points</h3>
            <ul class="mt-3 space-y-2 text-sm">
                @foreach($pointValues as $action => $value)
                    @continue($value <= 0)
                    <li class="flex justify-between gap-3"><span class="text-gray-700">{{ \App\Models\PointTransaction::LABELS[$action] ?? $action }}</span><span class="font-semibold text-gray-900 whitespace-nowrap">+{{ $value }}</span></li>
                @endforeach
            </ul>
            <h4 class="mt-5 text-sm font-semibold text-gray-900">Levels</h4>
            <ol class="mt-2 space-y-1 text-sm">
                @foreach($levels as $i => [$min, $name])
                <li class="flex justify-between gap-3 {{ $i === $level['index'] ? 'font-semibold text-primary-700' : 'text-gray-600' }}"><span>{{ $i + 1 }}. {{ $name }}</span><span>{{ number_format($min) }}</span></li>
                @endforeach
            </ol>
        </section>
    </div>
</div>
@endsection
