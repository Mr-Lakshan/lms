@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Messages')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <div class="flex items-end justify-between gap-4">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Messages</h2>
            <p class="mt-2 text-sm text-gray-600">Private conversations{{ $user->isStudent() ? ' with your teachers' : ' with your students and colleagues' }}.</p>
        </div>
        <a href="{{ route('messages.create') }}" class="shrink-0 whitespace-nowrap inline-flex items-center px-5 py-2.5 bg-primary-600 text-white rounded-lg font-medium hover:bg-primary-700">New message</a>
    </div>

    <div class="bg-white rounded-lg shadow-sm divide-y divide-gray-100">
        @forelse($conversations as $conversation)
        @php
            $other = $conversation->otherParticipant($user);
            $unread = $conversation->isUnreadFor($user);
            $last = $conversation->latestMessage;
        @endphp
        <a href="{{ route('messages.show', $conversation) }}" class="flex items-start gap-4 p-4 hover:bg-gray-50 {{ $unread ? 'bg-primary-50/40' : '' }}">
            @if($other?->avatar_url)
                <img loading="lazy" decoding="async" src="{{ $other->avatar_url }}" alt="" class="h-10 w-10 rounded-full object-cover flex-shrink-0">
            @else
                <div class="h-10 w-10 rounded-full bg-primary-500 flex items-center justify-center text-white text-xs font-semibold flex-shrink-0">{{ $other?->initials ?? '?' }}</div>
            @endif
            <div class="min-w-0 flex-1">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm {{ $unread ? 'font-bold text-gray-900' : 'font-medium text-gray-900' }} truncate">
                        {{ $other->name ?? 'Deleted user' }}
                        <span class="font-normal text-xs text-gray-500">· {{ ucfirst(str_replace('_', ' ', $other->role ?? '')) }}</span>
                    </p>
                    <span class="text-xs text-gray-400 flex-shrink-0">{{ $conversation->last_message_at?->diffForHumans() }}</span>
                </div>
                @if($conversation->subject || $conversation->course)
                <p class="text-xs text-gray-500 truncate">{{ $conversation->subject }}{{ $conversation->subject && $conversation->course ? ' · ' : '' }}{{ $conversation->course?->title }}</p>
                @endif
                <p class="text-sm {{ $unread ? 'text-gray-900' : 'text-gray-500' }} truncate mt-0.5">
                    {{ $last && $last->user_id === $user->id ? 'You: ' : '' }}{{ Str::limit($last->body ?? '', 120) }}
                </p>
            </div>
            @if($unread)<span class="mt-2 h-2.5 w-2.5 rounded-full bg-primary-600 flex-shrink-0"></span>@endif
        </a>
        @empty
        <p class="p-12 text-center text-sm text-gray-500">No messages yet.</p>
        @endforelse
    </div>
    <div>{{ $conversations->links() }}</div>
</div>
@endsection
