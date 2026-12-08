@extends($panelLayout ?? 'layouts.student')

@section('title', 'Announcements')

@section('content')
@php $isStaff = in_array(auth()->user()->role, ['org_admin', 'teacher'], true); @endphp
<div class="max-w-3xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Announcements</h2>
            <p class="mt-2 text-sm text-gray-600">
                {{ $isStaff ? 'News sent to you by your organization.' : 'News from your teachers and your organization.' }}
            </p>
        </div>
        @if($isStaff)
            <a href="{{ route('admin.announcements.index') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700">Post &amp; manage announcements →</a>
        @endif
    </div>

    <div class="flex gap-2">
        <a href="{{ route('announcements.inbox') }}" class="px-4 py-2 rounded-lg text-sm font-medium {{ ! $showPast ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}">Current</a>
        <a href="{{ route('announcements.inbox', ['past' => 1]) }}" class="px-4 py-2 rounded-lg text-sm font-medium {{ $showPast ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}">
            Past <span class="opacity-75">({{ $pastCount }})</span>
        </a>
    </div>

    <div class="bg-white rounded-lg shadow-sm divide-y divide-gray-100 overflow-hidden">
        @forelse($announcements as $announcement)
            @include('partials.announcement-card', ['announcement' => $announcement, 'unread' => in_array($announcement->id, $unreadIds, true)])
        @empty
            <p class="p-10 text-center text-sm text-gray-500">{{ $showPast ? 'No past announcements.' : 'No announcements right now.' }}</p>
        @endforelse
    </div>
    <div>{{ $announcements->links() }}</div>
</div>
@endsection
