@extends($panelLayout ?? 'layouts.student')

@section('title', 'Notifications')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Notifications</h2>
            <p class="mt-2 text-sm text-gray-600">{{ $unreadCount ? $unreadCount . ' unread' : "You're all caught up." }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($unreadCount)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button type="submit" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Mark all as read</button>
            </form>
            @endif
            <a href="{{ route('notifications.preferences') }}" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Settings</a>
        </div>
    </div>

    <div class="flex gap-2">
        <a href="{{ route('notifications.index') }}" class="px-4 py-2 rounded-lg text-sm font-medium {{ ! $unreadOnly ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}">All</a>
        <a href="{{ route('notifications.index', ['unread' => 1]) }}" class="px-4 py-2 rounded-lg text-sm font-medium {{ $unreadOnly ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}">Unread <span class="opacity-75">({{ $unreadCount }})</span></a>
    </div>

    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <ul class="divide-y divide-gray-100">
            @forelse($notifications as $n)
            <li>
                <a href="{{ route('notifications.open', $n->id) }}" class="flex gap-4 px-5 py-4 hover:bg-gray-50 {{ $n->read_at ? '' : 'bg-primary-50/40' }}">
                    @include('partials.notification-icon', ['icon' => $n->data['icon'] ?? 'bell', 'size' => 'w-10 h-10'])
                    <div class="min-w-0 flex-1">
                        <p class="text-sm text-gray-900 {{ $n->read_at ? '' : 'font-semibold' }}">{{ $n->data['title'] ?? 'Notification' }}</p>
                        @if(! empty($n->data['body']))<p class="text-sm text-gray-600 mt-0.5">{{ $n->data['body'] }}</p>@endif
                        <p class="text-xs text-gray-400 mt-1" title="{{ \App\Support\Regional::format($n->created_at, 'M j, Y g:i A') }}">{{ $n->created_at->diffForHumans() }}</p>
                    </div>
                    @unless($n->read_at)<span class="mt-2 w-2.5 h-2.5 rounded-full bg-primary-600 shrink-0" aria-label="Unread"></span>@endunless
                </a>
            </li>
            @empty
            <li class="px-5 py-14 text-center text-sm text-gray-500">{{ $unreadOnly ? 'No unread notifications.' : 'No notifications yet.' }}</li>
            @endforelse
        </ul>
    </div>
    <div class="flex items-center justify-between">
        <div>{{ $notifications->links() }}</div>
        @if(! $unreadOnly && $notifications->total() > $unreadCount)
        <form method="POST" action="{{ route('notifications.clear-read') }}" onsubmit="return confirm('Remove all read notifications?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-sm text-gray-500 hover:text-red-700">Clear read notifications</button>
        </form>
        @endif
    </div>
</div>
@endsection
