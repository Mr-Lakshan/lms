@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Conversation with ' . ($other->name ?? 'user'))

@section('content')
<div class="max-w-3xl mx-auto space-y-4">
    <nav class="text-sm text-gray-500">
        <a href="{{ route('messages.index') }}" class="hover:text-primary-600">Messages</a>
        <span class="mx-2">/</span>
        <span class="text-gray-700 font-medium">{{ $other->name ?? 'Deleted user' }}</span>
    </nav>

    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <h1 class="text-lg font-bold text-gray-900">{{ $other->name ?? 'Deleted user' }}</h1>
            <p class="text-xs text-gray-500">
                {{ ucfirst(str_replace('_', ' ', $other->role ?? '')) }}
                @if($conversation->subject) · {{ $conversation->subject }} @endif
                @if($conversation->course) · {{ $conversation->course->title }} @endif
            </p>
        </div>

        <div class="p-6 space-y-4 max-h-[60vh] overflow-y-auto" id="thread">
            @foreach($conversation->messages as $message)
            @php $mine = $message->user_id === $user->id; @endphp
            <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}" @if($loop->last) id="latest" @endif>
                <div class="max-w-[80%]">
                    <div class="px-4 py-3 rounded-2xl text-sm whitespace-pre-line {{ $mine ? 'bg-primary-600 text-white rounded-br-sm' : 'bg-gray-100 text-gray-900 rounded-bl-sm' }}">{{ $message->body }}</div>
                    <p class="mt-1 text-xs text-gray-400 {{ $mine ? 'text-right' : '' }}">{{ $mine ? 'You' : ($message->sender->name ?? 'Deleted user') }} · {{ \App\Support\Regional::format($message->created_at, 'M j, g:i A') }}</p>
                </div>
            </div>
            @endforeach
        </div>

        <form method="POST" action="{{ route('messages.reply', $conversation) }}" class="p-4 border-t border-gray-100 flex flex-col sm:flex-row gap-3">
            @csrf
            <textarea name="body" rows="2" required placeholder="Write a reply…" class="flex-1 px-3 py-2.5 border border-gray-300 rounded-lg text-sm @error('body') border-red-500 @enderror"></textarea>
            <button type="submit" class="px-6 py-2.5 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-primary-700 sm:self-end">Send</button>
        </form>
        @error('body') <p class="px-4 pb-3 text-sm text-red-600">{{ $message }}</p> @enderror
    </div>
</div>
<script>
    (function () { const t = document.getElementById('thread'); if (t) t.scrollTop = t.scrollHeight; })();
</script>
@endsection
