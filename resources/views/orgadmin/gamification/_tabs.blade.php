{{-- Tabs shared by Settings and the Gamification pages. --}}
@php
    $pendingRewards = \App\Models\RewardRedemption::where('organization_id', auth()->user()->organization_id)->where('status', 'pending')->count();
    $tabs = [
        ['admin.settings.index', 'admin.settings.*', 'Organization'],
        ['admin.security.edit', 'admin.security.*', 'Security'],
        ['admin.activity.index', 'admin.activity.*', 'Activity log'],
        ['admin.ai.settings', 'admin.ai.*', 'AI'],
        ['admin.gamification.settings', 'admin.gamification.settings*', 'Gamification'],
        ['admin.gamification.badges', 'admin.gamification.badges*', 'Badges'],
        ['admin.gamification.rewards', 'admin.gamification.rewards*', 'Rewards'],
        ['admin.gamification.redemptions', 'admin.gamification.redemptions*', 'Reward requests', $pendingRewards],
        ['leaderboard', 'leaderboard', 'Leaderboard'],
    ];
@endphp
<nav class="mb-6 -mx-4 sm:mx-0 overflow-x-auto" aria-label="Settings sections">
    <div class="flex gap-1 border-b border-gray-200 px-4 sm:px-0 min-w-max">
        @foreach($tabs as $tab)
            @php [$route, $match, $label] = $tab; $count = $tab[3] ?? null; @endphp
            @php $active = request()->routeIs($match); @endphp
            <a href="{{ route($route) }}" @if($active) aria-current="page" @endif
               class="inline-flex items-center gap-1.5 px-4 py-2.5 -mb-px border-b-2 text-sm font-medium whitespace-nowrap {{ $active ? 'border-primary-600 text-primary-700' : 'border-transparent text-gray-500 hover:text-gray-800 hover:border-gray-300' }}">
                {{ $label }}
                @if(! empty($count))<span class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full bg-amber-500 text-white text-xs text-center">{{ $count }}</span>@endif
            </a>
        @endforeach
    </div>
</nav>
