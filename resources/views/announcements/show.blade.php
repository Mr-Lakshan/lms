@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', $announcement->title)

@section('content')
@php
    $roleLabel = fn ($r) => ['org_admin' => 'Admin', 'teacher' => 'Teacher', 'student' => 'Student'][$r] ?? ucfirst($r);
@endphp
<div class="max-w-5xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500">
        <a href="{{ route('admin.announcements.index') }}" class="hover:text-primary-600">Announcements</a> /
        <span class="text-gray-700 font-medium">{{ \Illuminate\Support\Str::limit($announcement->title, 60) }}</span>
    </nav>

    <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4">
        <div class="min-w-0">
            <h2 class="text-3xl font-bold text-gray-900 break-words">{{ $announcement->title }}</h2>
            <p class="mt-2 text-sm text-gray-600 flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $announcement->audience_color }}">{{ $announcement->audience_label }}</span>
                <span>by {{ $announcement->author->name ?? 'Staff' }} · {{ \App\Support\Regional::format($announcement->created_at, 'M j, Y g:i A') }}</span>
                @if($announcement->updated_at->gt($announcement->created_at->addMinute()))<span class="text-gray-400">· edited {{ $announcement->updated_at->diffForHumans() }}</span>@endif
                @if($announcement->is_pinned)<span class="text-amber-700 font-medium">· pinned</span>@endif
            </p>
            @if($announcement->expires_at)
                <p class="mt-1 text-sm {{ $announcement->isExpired() ? 'text-gray-500' : 'text-amber-700' }}">
                    {{ $announcement->isExpired() ? 'Ended' : 'Shown until' }} {{ \App\Support\Regional::format($announcement->expires_at, 'M j, Y g:i A') }}
                </p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2 shrink-0">
            <a href="{{ route('admin.announcements.edit', $announcement) }}" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-primary-700">Edit</a>
            <form method="POST" action="{{ route('admin.announcements.expire', $announcement) }}">
                @csrf
                <button type="submit" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">
                    {{ $announcement->isExpired() ? 'Show again' : 'End now' }}
                </button>
            </form>
            <form method="POST" action="{{ route('admin.announcements.destroy', $announcement) }}" onsubmit="return confirm('Delete this announcement? This cannot be undone.')">
                @csrf
                @method('DELETE')
                <button type="submit" class="px-4 py-2 border border-red-200 bg-white text-red-700 rounded-lg text-sm font-medium hover:bg-red-50">Delete</button>
            </form>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-6 text-gray-800 whitespace-pre-line break-words">{{ $announcement->body }}</div>

    <!-- Reach -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @foreach([
            ['Sent to', number_format($stats['total']), 'people right now'],
            ['Seen by', number_format($stats['read']), $stats['percent'] . '% of them'],
            ['Not seen yet', number_format($notReadTotal), 'people'],
            ['Emailed', number_format($announcement->emailed_count), $announcement->emailed_at ? \App\Support\Regional::format($announcement->emailed_at, 'M j, Y') : 'not emailed'],
        ] as [$label, $value, $hint])
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-5">
            <p class="text-sm text-gray-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $value }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
        </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <section class="bg-white rounded-lg shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100"><h3 class="font-semibold text-gray-900">Seen ({{ $reads->count() }})</h3></div>
            <ul class="divide-y divide-gray-100 max-h-96 overflow-y-auto">
                @forelse($reads as $read)
                <li class="px-6 py-3 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900 truncate">{{ $read->user->name }}</p>
                        <p class="text-xs text-gray-500 truncate">{{ $roleLabel($read->user->role) }} · {{ $read->user->email }}</p>
                    </div>
                    <span class="shrink-0 text-xs text-gray-500">{{ $read->read_at->diffForHumans() }}</span>
                </li>
                @empty
                <li class="px-6 py-10 text-center text-sm text-gray-500">Nobody has seen it yet.</li>
                @endforelse
            </ul>
        </section>

        <section class="bg-white rounded-lg shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-900">Not seen yet ({{ $notReadTotal }})</h3>
                @if($notReadTotal > $notRead->count())<p class="text-xs text-gray-500">Showing the first {{ $notRead->count() }}.</p>@endif
            </div>
            <ul class="divide-y divide-gray-100 max-h-96 overflow-y-auto">
                @forelse($notRead as $person)
                <li class="px-6 py-3 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900 truncate">{{ $person->name }}</p>
                        <p class="text-xs text-gray-500 truncate">{{ $roleLabel($person->role) }} · {{ $person->email }}</p>
                    </div>
                    <a href="{{ route('messages.create', array_filter(['to' => $person->id, 'course' => $announcement->course_id])) }}" class="shrink-0 text-xs font-medium text-primary-600 hover:underline">Message</a>
                </li>
                @empty
                <li class="px-6 py-10 text-center text-sm text-gray-500">Everyone has seen it.</li>
                @endforelse
            </ul>
        </section>
    </div>
    <p class="text-xs text-gray-500">An announcement counts as seen when the person opens their Announcements page while it's showing.</p>
</div>
@endsection
