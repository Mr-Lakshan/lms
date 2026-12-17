{{-- Bell with unread badge and a dropdown of the latest notifications. Data comes from a view composer. --}}
<div class="relative mr-3 sm:mr-4"
    x-data="{
        open: false,
        unread: {{ (int) $bellUnread }},
        poll() {
            fetch('{{ route('notifications.count') }}', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(r => r.ok ? r.json() : null)
                .then(d => { if (d && typeof d.unread === 'number') this.unread = d.unread; })
                .catch(() => {});
        }
    }"
    x-init="setInterval(() => { if (! document.hidden) poll() }, 60000)"
    x-on:keydown.escape.window="open = false"
    x-on:click.outside="open = false">
    <button type="button" x-on:click="open = !open" class="relative p-2 rounded-full text-gray-500 hover:text-gray-700 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
        :aria-expanded="open.toString()" aria-haspopup="true"
        :aria-label="unread ? `{{ __('Notifications') }}, ${unread} {{ __('unread') }}` : '{{ __('Notifications') }}'">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
        <span x-show="unread > 0" x-cloak x-text="unread > 99 ? '99+' : unread"
            class="absolute -top-0.5 -right-0.5 min-w-[1.25rem] h-5 px-1 rounded-full bg-red-600 text-white text-[11px] font-bold leading-5 text-center">{{ $bellUnread ?: '' }}</span>
    </button>

    <div x-show="open" x-cloak x-transition.origin.top.right
        class="absolute right-0 z-50 mt-2 w-80 sm:w-96 bg-white rounded-lg shadow-lg ring-1 ring-black/5 overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
            <p class="font-semibold text-gray-900">{{ __('Notifications') }}</p>
            @if($bellUnread)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="text-xs font-medium text-primary-600 hover:underline">{{ __('Mark all as read') }}</button>
                </form>
            @endif
        </div>
        <ul class="max-h-96 overflow-y-auto divide-y divide-gray-100">
            @forelse($bellItems as $n)
                <li>
                    <a href="{{ route('notifications.open', $n->id) }}" class="flex gap-3 px-4 py-3 hover:bg-gray-50 {{ $n->read_at ? '' : 'bg-primary-50/40' }}">
                        @include('partials.notification-icon', ['icon' => $n->data['icon'] ?? 'bell'])
                        <div class="min-w-0 flex-1">
                            <p class="text-sm text-gray-900 {{ $n->read_at ? '' : 'font-semibold' }} line-clamp-2">{{ $n->data['title'] ?? 'Notification' }}</p>
                            @if(! empty($n->data['body']))<p class="text-xs text-gray-500 line-clamp-2">{{ $n->data['body'] }}</p>@endif
                            <p class="text-xs text-gray-400 mt-0.5">{{ $n->created_at->diffForHumans() }}</p>
                        </div>
                        @unless($n->read_at)<span class="mt-1.5 w-2 h-2 rounded-full bg-primary-600 shrink-0" aria-label="Unread"></span>@endunless
                    </a>
                </li>
            @empty
                <li class="px-4 py-10 text-center text-sm text-gray-500">{{ __("You're all caught up.") }}</li>
            @endforelse
        </ul>
        <div class="px-4 py-2.5 border-t border-gray-100 flex items-center justify-between text-sm">
            <a href="{{ route('notifications.index') }}" class="font-medium text-primary-600 hover:underline">{{ __('See all') }}</a>
            <a href="{{ route('notifications.preferences') }}" class="text-gray-500 hover:text-gray-700">{{ __('Settings') }}</a>
        </div>
    </div>
</div>
